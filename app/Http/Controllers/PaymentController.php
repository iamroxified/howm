<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use App\Models\Book;
use App\Models\BookOrder;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Mail\SendBook;
use App\Support\PaystackConfiguration;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PaymentController extends Controller
{
    /** Start checkout with the payment provider selected for this order. */
    public function redirectToGateway(Request $request): Response
    {
        $validated = $request->validate([
            'book_id' => 'required|exists:books,id',
            'quantity' => 'required|integer|min:1',
            'phone' => 'nullable|string|max:30',
            'location' => 'nullable|string|max:255',
            'purchase_country' => 'required|string|max:100',
        ]);

        $user = $request->user();
        $userId = (int) $user->getAuthIdentifier();

        $result = DB::transaction(function () use ($validated, $request, $user, $userId) {
            $book = Book::query()->lockForUpdate()->findOrFail($validated['book_id']);

            if ($book->hasActivePurchaseFor($userId)) {
                return ['state' => 'owned', 'book' => $book];
            }

            $orderNeedsReview = BookOrder::query()
                ->where('book_id', $book->id)
                ->where('user_id', $userId)
                ->where('status', 'review')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($orderNeedsReview) {
                return ['state' => 'review', 'book' => $book];
            }

            $pendingOrders = BookOrder::query()
                ->where('book_id', $book->id)
                ->where('user_id', $userId)
                ->where('status', 'pending')
                ->latest('id')
                ->lockForUpdate()
                ->get();

            if ($pendingOrders->count() > 1) {
                foreach ($pendingOrders as $pendingOrder) {
                    $pendingOrder->update(['status' => 'review', 'checkout_url' => null]);
                }

                return ['state' => 'review', 'book' => $book];
            }

            if ($pendingOrders->isNotEmpty()) {
                return ['state' => 'order', 'book' => $book, 'order' => $pendingOrders->first()];
            }

            $provider = $request->validate([
                'payment_provider' => 'required|string|in:paystack,stripe,paypal',
            ])['payment_provider'];

            $isNigeria = \in_array(strtolower(trim($validated['purchase_country'])), ['nigeria', 'ng'], true);
            if (($isNigeria && $provider !== 'paystack') || (! $isNigeria && $provider === 'paystack')) {
                return ['response' => back()->withInput()->withErrors([
                    'payment_provider' => 'Choose a payment method available for your purchase region.',
                ])];
            }

            $unitAmount = $isNigeria ? $book->bk_amount : $book->international_price;
            $currency = $isNigeria
                ? ($book->nigerian_price_currency ?: 'NGN')
                : ($book->international_price_currency ?: 'USD');

            if ($unitAmount === null || (float) $unitAmount <= 0) {
                return ['response' => back()->withInput()->withErrors([
                    'purchase_country' => 'Pricing is not configured for this purchase region. Please contact the bookstore.',
                ])];
            }

            if (! $this->providerIsConfigured($provider)) {
                Log::error('Book checkout aborted because the selected provider is not configured.', [
                    'payment_provider' => $provider,
                ]);

                return ['response' => back()->withInput()->with('error', 'This payment method is temporarily unavailable. Please choose another method or contact support.')];
            }

            $amount = round((float) $unitAmount * (int) $validated['quantity'], 2);
            $reference = 'book_'.Str::uuid();
            $bookOrder = BookOrder::create([
                'name' => trim($user->first_name.' '.$user->last_name),
                'full_name' => trim($user->first_name.' '.$user->last_name) ?: $user->email,
                'email' => $user->email,
                'phone' => $validated['phone'] ?? null,
                'book_id' => $book->id,
                'quantity' => (int) $validated['quantity'],
                'amount' => $amount,
                'status' => 'pending',
                'payment_provider' => $provider,
                'paystack_reference' => $provider === 'paystack' ? $reference : null,
                'provider_reference' => $provider === 'paystack' ? $reference : null,
                'user_id' => $user->id,
                'purchase_country' => $validated['purchase_country'],
                'transaction_currency' => $currency,
                'license_region' => $isNigeria ? 'nigerian' : 'international',
                'order_reference' => $reference,
                'location' => $validated['location'] ?? null,
            ]);

            return ['state' => 'order', 'book' => $book, 'order' => $bookOrder];
        });

        if (isset($result['response'])) {
            return $result['response'];
        }

        if ($result['state'] === 'owned') {
            return redirect()->route('books.reader', $result['book'])
                ->with('info', 'You already own this book. Open it from your library.');
        }

        if ($result['state'] === 'review') {
            return redirect()->route('books.show', $result['book'])
                ->with('error', 'Your previous payment needs support review. No new payment was started.');
        }

        $book = $result['book'];
        $bookOrder = $result['order'];

        if ($bookOrder->checkout_url) {
            return Redirect::away($bookOrder->checkout_url);
        }

        if (! $this->providerIsConfigured($bookOrder->payment_provider)) {
            Log::error('Book payment could not resume because its provider is not configured.', [
                'book_order_id' => $bookOrder->id,
                'payment_provider' => $bookOrder->payment_provider,
            ]);

            return back()->withInput()->with('error', 'Your existing order is saved, but its payment method is temporarily unavailable. Please contact support.');
        }

        return match ($bookOrder->payment_provider) {
            'paystack' => $this->initializePaystack($bookOrder, $book),
            'stripe' => $this->initializeStripe($bookOrder, $book),
            'paypal' => $this->initializePaypal($bookOrder, $book),
        };
    }

    /**
     * Obtain Paystack payment information
     *
     * @return \Illuminate\Http\Response
     */
    public function handleGatewayCallback(Request $request): Response|View
    {
        if (! PaystackConfiguration::isConfigured()) {
            Log::error('Paystack callback aborted: a live PAYSTACK_SECRET_KEY is not configured for production.');
            return redirect()->route('home')->with('error', 'Payment verification is temporarily unavailable.');
        }

        $reference = $request->query('reference', $request->query('trxref'));
        if (! is_string($reference) || ! preg_match('/^[A-Za-z0-9_-]{8,100}$/', $reference)) {
            return redirect()->route('books.index')->with('error', 'Payment reference is missing or invalid.');
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . config('services.paystack.secret_key'),
            ])->get("https://api.paystack.co/transaction/verify/{$reference}");

            $result = $response->json() ?? [];

            if ($response->successful() && ($result['data']['status'] ?? null) === 'success') {
                $transaction = $result['data'];
                $metadata = $transaction['metadata'] ?? [];
                $bookOrder = BookOrder::where('payment_provider', 'paystack')
                    ->where('paystack_reference', $reference)
                    ->first();

                $metadataOrderId = data_get($metadata, 'book_order_id');
                $metadataMatchesOrder = $bookOrder
                    && ($metadataOrderId === null || (string) $metadataOrderId === (string) $bookOrder->id);
                $requestedAmount = $transaction['requested_amount'] ?? $transaction['amount'] ?? 0;
                $paymentMatchesOrder = $metadataMatchesOrder
                    && ($transaction['reference'] ?? null) === $bookOrder->paystack_reference
                    && (int) $requestedAmount === (int) round((float) $bookOrder->amount * 100)
                    && strtoupper((string) ($transaction['currency'] ?? '')) === strtoupper((string) $bookOrder->transaction_currency);

                if ($paymentMatchesOrder) {
                    return $this->markOrderPaid($bookOrder);
                } else {
                    Log::error('Paystack verification did not match a pending bookstore order.', [
                        'book_order_id' => $bookOrder?->id,
                        'metadata_matches_order' => (bool) $metadataMatchesOrder,
                        'reference_matches' => ($transaction['reference'] ?? null) === $bookOrder?->paystack_reference,
                        'amount_matches' => $bookOrder && (int) $requestedAmount === (int) round((float) $bookOrder->amount * 100),
                        'currency_matches' => $bookOrder && strtoupper((string) ($transaction['currency'] ?? '')) === strtoupper((string) $bookOrder->transaction_currency),
                    ]);
                    $bookOrder?->update(['status' => 'review', 'checkout_url' => null]);
                    return redirect()->route('books.index')->with('error', 'Payment could not be matched to your order. Please contact support.');
                }

            } else {
                 Log::error('Paystack verification failed: ', $result);
                return redirect()->route('books.index')->with('error', 'Payment verification failed. Please contact support.');
            }
        } catch (\Exception $e) {
            Log::error('Payment callback error: ' . $e->getMessage());
            return redirect()->route('home')->with('error', 'An unexpected error occurred during payment verification.');
        }
    }

    public function handleStripeCallback(Request $request): Response|View
    {
        $sessionId = $request->query('session_id');
        if (! is_string($sessionId) || ! preg_match('/^cs_[A-Za-z0-9_]+$/', $sessionId)) {
            return redirect()->route('books.index')->with('error', 'Stripe payment session is missing or invalid.');
        }

        $bookOrder = BookOrder::where('payment_provider', 'stripe')
            ->where('provider_reference', $sessionId)
            ->first();

        if (! $bookOrder) {
            return redirect()->route('books.index')->with('error', 'Payment could not be matched to your order. Please contact support.');
        }

        if ($bookOrder->status === 'paid') {
            return $this->renderOrderSuccess($bookOrder);
        }

        if (! config('services.stripe.secret')) {
            Log::error('Stripe callback aborted: STRIPE_SECRET_KEY is not configured.');
            return redirect()->route('books.index')->with('error', 'Payment verification is temporarily unavailable.');
        }

        try {
            $response = Http::withToken(config('services.stripe.secret'))
                ->get('https://api.stripe.com/v1/checkout/sessions/'.rawurlencode($sessionId));
            $session = $response->json() ?? [];

            $paymentMatchesOrder = $response->successful()
                && ($session['id'] ?? null) === $sessionId
                && ($session['payment_status'] ?? null) === 'paid'
                && (string) ($session['client_reference_id'] ?? '') === (string) $bookOrder->id
                && (string) data_get($session, 'metadata.book_order_id', '') === (string) $bookOrder->id
                && (int) ($session['amount_total'] ?? 0) === (int) round((float) $bookOrder->amount * 100)
                && strtoupper((string) ($session['currency'] ?? '')) === strtoupper((string) $bookOrder->transaction_currency);

            if ($paymentMatchesOrder) {
                return $this->markOrderPaid($bookOrder);
            }

            Log::error('Stripe verification did not match a pending bookstore order.', [
                'book_order_id' => $bookOrder->id,
                'session_id' => $sessionId,
            ]);
            if ($response->successful() && ($session['payment_status'] ?? null) === 'paid') {
                $bookOrder->update(['status' => 'review', 'checkout_url' => null]);
            }

            return redirect()->route('books.index')->with('error', 'Payment could not be verified. Please contact support.');
        } catch (Throwable $exception) {
            Log::error('Stripe callback error.', [
                'book_order_id' => $bookOrder->id,
                'message' => $exception->getMessage(),
            ]);

            return redirect()->route('books.index')->with('error', 'Payment verification failed. Please contact support.');
        }
    }

    public function handlePaypalCallback(Request $request): Response|View
    {
        $paypalOrderId = $request->query('token');
        if (! is_string($paypalOrderId) || ! preg_match('/^[A-Za-z0-9]+$/', $paypalOrderId)) {
            return redirect()->route('books.index')->with('error', 'PayPal order is missing or invalid.');
        }

        $bookOrder = BookOrder::where('payment_provider', 'paypal')
            ->where('provider_reference', $paypalOrderId)
            ->first();

        if (! $bookOrder) {
            return redirect()->route('books.index')->with('error', 'Payment could not be matched to your order. Please contact support.');
        }

        if ($bookOrder->status === 'paid') {
            return $this->renderOrderSuccess($bookOrder);
        }

        if (! $this->providerIsConfigured('paypal')) {
            Log::error('PayPal callback aborted because credentials are not configured.', [
                'book_order_id' => $bookOrder->id,
            ]);

            return redirect()->route('books.index')->with('error', 'Payment verification is temporarily unavailable.');
        }

        try {
            $accessToken = $this->paypalAccessToken();
            if (! $accessToken) {
                return redirect()->route('books.index')->with('error', 'Payment verification is temporarily unavailable.');
            }

            $response = Http::withToken($accessToken)
                ->withHeaders(['PayPal-Request-Id' => substr((string) $bookOrder->order_reference, -36)])
                ->post(
                    rtrim(config('services.paypal.base_url'), '/').'/v2/checkout/orders/'.rawurlencode($paypalOrderId).'/capture'
                );
            $result = $response->json() ?? [];
            $purchaseUnit = $result['purchase_units'][0] ?? [];
            $capture = $purchaseUnit['payments']['captures'][0] ?? [];
            $captureAmount = $capture['amount'] ?? [];

            $paymentMatchesOrder = $response->successful()
                && ($result['id'] ?? null) === $paypalOrderId
                && ($result['status'] ?? null) === 'COMPLETED'
                && (string) ($purchaseUnit['custom_id'] ?? $purchaseUnit['reference_id'] ?? '') === (string) $bookOrder->id
                && ($capture['status'] ?? null) === 'COMPLETED'
                && number_format((float) ($captureAmount['value'] ?? 0), 2, '.', '') === number_format((float) $bookOrder->amount, 2, '.', '')
                && strtoupper((string) ($captureAmount['currency_code'] ?? '')) === strtoupper((string) $bookOrder->transaction_currency);

            if ($paymentMatchesOrder) {
                return $this->markOrderPaid($bookOrder);
            }

            Log::error('PayPal verification did not match a pending bookstore order.', [
                'book_order_id' => $bookOrder->id,
                'paypal_order_id' => $paypalOrderId,
            ]);
            if ($response->successful()
                && ($result['status'] ?? null) === 'COMPLETED'
                && ($capture['status'] ?? null) === 'COMPLETED') {
                $bookOrder->update(['status' => 'review', 'checkout_url' => null]);
            }

            return redirect()->route('books.index')->with('error', 'Payment could not be verified. Please contact support.');
        } catch (Throwable $exception) {
            Log::error('PayPal callback error.', [
                'book_order_id' => $bookOrder->id,
                'message' => $exception->getMessage(),
            ]);

            return redirect()->route('books.index')->with('error', 'Payment verification failed. Please contact support.');
        }
    }

    private function providerIsConfigured(string $provider): bool
    {
        return match ($provider) {
            'paystack' => PaystackConfiguration::isConfigured(),
            'stripe' => (bool) config('services.stripe.secret'),
            'paypal' => (bool) config('services.paypal.client_id') && (bool) config('services.paypal.client_secret'),
            default => false,
        };
    }

    private function initializePaystack(BookOrder $bookOrder, Book $book): Response
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.config('services.paystack.secret_key'),
                'Content-Type' => 'application/json',
                'Cache-Control' => 'no-cache',
            ])->post('https://api.paystack.co/transaction/initialize', [
                'email' => $bookOrder->email,
                'amount' => (int) round((float) $bookOrder->amount * 100),
                'currency' => $bookOrder->transaction_currency,
                'reference' => $bookOrder->paystack_reference,
                'callback_url' => route('payment.callback'),
                'metadata' => [
                    'book_order_id' => $bookOrder->id,
                    'book_id' => $book->id,
                    'quantity' => $bookOrder->quantity,
                    'purchase_country' => $bookOrder->purchase_country,
                ],
            ]);

            $result = $response->json() ?? [];
            $authorizationUrl = data_get($result, 'data.authorization_url');
            if ($response->successful() && ($result['status'] ?? false) && is_string($authorizationUrl)) {
                $bookOrder->update(['checkout_url' => $authorizationUrl]);
                return Redirect::away($authorizationUrl);
            }

            Log::error('Paystack initialization failed.', [
                'book_order_id' => $bookOrder->id,
                'status' => $response->status(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Paystack initialization error.', [
                'book_order_id' => $bookOrder->id,
                'message' => $exception->getMessage(),
            ]);
        }

        return $this->failInitialization($bookOrder);
    }

    private function initializeStripe(BookOrder $bookOrder, Book $book): Response
    {
        try {
            $unitAmount = (int) round(((float) $bookOrder->amount / (int) $bookOrder->quantity) * 100);
            $response = Http::asForm()
                ->withToken(config('services.stripe.secret'))
                ->withHeaders(['Idempotency-Key' => $bookOrder->order_reference])
                ->post('https://api.stripe.com/v1/checkout/sessions', [
                    'mode' => 'payment',
                    'success_url' => route('payment.stripe.callback').'?session_id={CHECKOUT_SESSION_ID}',
                    'cancel_url' => route('books.checkout', [
                        'book' => $book->id,
                        'payment_cancelled' => 1,
                        'purchase_country' => $bookOrder->purchase_country,
                    ]),
                    'client_reference_id' => (string) $bookOrder->id,
                    'metadata' => ['book_order_id' => (string) $bookOrder->id],
                    'line_items' => [[
                        'quantity' => (int) $bookOrder->quantity,
                        'price_data' => [
                            'currency' => strtolower($bookOrder->transaction_currency),
                            'unit_amount' => $unitAmount,
                            'product_data' => ['name' => $book->bk_title],
                        ],
                    ]],
                ]);

            $result = $response->json() ?? [];
            $checkoutUrl = $result['url'] ?? null;
            $sessionId = $result['id'] ?? null;

            if ($response->successful() && is_string($checkoutUrl) && is_string($sessionId)) {
                $bookOrder->update([
                    'provider_reference' => $sessionId,
                    'checkout_url' => $checkoutUrl,
                ]);
                return Redirect::away($checkoutUrl);
            }

            Log::error('Stripe checkout initialization failed.', [
                'book_order_id' => $bookOrder->id,
                'status' => $response->status(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Stripe checkout initialization error.', [
                'book_order_id' => $bookOrder->id,
                'message' => $exception->getMessage(),
            ]);
        }

        return $this->failInitialization($bookOrder);
    }

    private function initializePaypal(BookOrder $bookOrder, Book $book): Response
    {
        try {
            $accessToken = $this->paypalAccessToken();
            if (! $accessToken) {
                return $this->failInitialization($bookOrder);
            }

            $baseUrl = rtrim(config('services.paypal.base_url'), '/');
            $response = Http::withToken($accessToken)
                ->withHeaders(['PayPal-Request-Id' => substr((string) $bookOrder->order_reference, -36)])
                ->post($baseUrl.'/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => (string) $bookOrder->id,
                    'custom_id' => (string) $bookOrder->id,
                    'invoice_id' => $bookOrder->order_reference,
                    'amount' => [
                        'currency_code' => strtoupper($bookOrder->transaction_currency),
                        'value' => number_format((float) $bookOrder->amount, 2, '.', ''),
                    ],
                    'description' => $book->bk_title,
                ]],
                'application_context' => [
                    'brand_name' => config('app.name'),
                    'return_url' => route('payment.paypal.callback'),
                    'cancel_url' => route('books.checkout', [
                        'book' => $book->id,
                        'payment_cancelled' => 1,
                        'purchase_country' => $bookOrder->purchase_country,
                    ]),
                ],
            ]);

            $result = $response->json() ?? [];
            $paypalOrderId = $result['id'] ?? null;
            $approvalLink = collect($result['links'] ?? [])->firstWhere('rel', 'approve');
            $approvalUrl = $approvalLink['href'] ?? null;

            if ($response->successful() && is_string($paypalOrderId) && is_string($approvalUrl)) {
                $bookOrder->update([
                    'provider_reference' => $paypalOrderId,
                    'checkout_url' => $approvalUrl,
                ]);
                return Redirect::away($approvalUrl);
            }

            Log::error('PayPal checkout initialization failed.', [
                'book_order_id' => $bookOrder->id,
                'status' => $response->status(),
            ]);
        } catch (Throwable $exception) {
            Log::error('PayPal checkout initialization error.', [
                'book_order_id' => $bookOrder->id,
                'message' => $exception->getMessage(),
            ]);
        }

        return $this->failInitialization($bookOrder);
    }

    private function paypalAccessToken(): ?string
    {
        $response = Http::asForm()
            ->withBasicAuth(config('services.paypal.client_id'), config('services.paypal.client_secret'))
            ->post(rtrim(config('services.paypal.base_url'), '/').'/v1/oauth2/token', [
                'grant_type' => 'client_credentials',
            ]);

        $accessToken = $response->json('access_token');
        if (! $response->successful() || ! is_string($accessToken) || $accessToken === '') {
            Log::error('PayPal access token request failed.', ['status' => $response->status()]);
            return null;
        }

        return $accessToken;
    }

    private function failInitialization(BookOrder $bookOrder): RedirectResponse
    {
        return back()->withInput()->with('error', 'Your order is saved, but we could not start the payment. Return to checkout to resume the same order.');
    }

    private function markOrderPaid(BookOrder $bookOrder): View|RedirectResponse
    {
        $paymentResult = DB::transaction(function () use ($bookOrder) {
            Book::query()->lockForUpdate()->findOrFail($bookOrder->book_id);
            $lockedOrder = BookOrder::query()->lockForUpdate()->findOrFail($bookOrder->id);

            if ($lockedOrder->status === 'paid') {
                return [
                    'requires_review' => false,
                    'order' => $lockedOrder,
                    'should_send_email' => false,
                ];
            }

            if ($lockedOrder->hasOtherActivePurchase()) {
                $lockedOrder->update(['status' => 'review', 'checkout_url' => null]);

                return ['requires_review' => true];
            }

            $shouldSendEmail = $lockedOrder->status !== 'paid';
            if ($shouldSendEmail) {
                $lockedOrder->update([
                    'status' => 'paid',
                    'checkout_url' => null,
                    'order_reference' => $lockedOrder->order_reference
                        ?: $lockedOrder->provider_reference
                        ?: $lockedOrder->paystack_reference,
                ]);
                $lockedOrder->refresh();
            }

            return [
                'requires_review' => false,
                'order' => $lockedOrder,
                'should_send_email' => $shouldSendEmail,
            ];
        });

        if ($paymentResult['requires_review']) {
            Log::warning('A payment was verified for a book the customer already owns.', [
                'book_order_id' => $bookOrder->id,
            ]);

            return redirect()->route('books.index')
                ->with('error', 'Payment was confirmed, but you already have an active purchase for this book. Contact support; do not pay again.');
        }

        $bookOrder = $paymentResult['order'];
        $shouldSendEmail = $paymentResult['should_send_email'];
        $book = Book::findOrFail($bookOrder->book_id);
        $downloadLink = route('books.library');

        if ($shouldSendEmail) {
            try {
                Mail::to($bookOrder->email)->send(new SendBook($bookOrder, $book, $downloadLink));
            } catch (Throwable $exception) {
                Log::error('Failed to send paid book order email.', [
                    'book_order_id' => $bookOrder->id,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        return view('books.success', [
            'order' => $bookOrder,
            'book' => $book,
            'downloadLink' => $downloadLink,
            'downloadUrl' => route('books.download', $book),
            'readerUrl' => route('books.reader', $book),
        ]);
    }

    private function renderOrderSuccess(BookOrder $bookOrder): View
    {
        $book = Book::findOrFail($bookOrder->book_id);

        return view('books.success', [
            'order' => $bookOrder,
            'book' => $book,
            'downloadLink' => route('books.library'),
            'downloadUrl' => route('books.download', $book),
            'readerUrl' => route('books.reader', $book),
        ]);
    }
}
