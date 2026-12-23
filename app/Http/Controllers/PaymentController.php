<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Http;
use App\Models\Book;
use App\Models\BookOrder;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Mail\SendBook;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    /**
     * Redirect the user to the Paystack payment page.
     *
     * @return \Illuminate\Http\Response
     */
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
        $book = Book::findOrFail($validated['book_id']);
        if ($book->hasActivePurchaseFor((int) $user->getAuthIdentifier())) {
            return redirect()->route('books.reader', $book)
                ->with('info', 'You already own this book. Open it from your library.');
        }

        $isNigeria = \in_array(strtolower(trim($validated['purchase_country'])), ['nigeria', 'ng'], true);
        $unitAmount = $isNigeria ? $book->bk_amount : $book->international_price;
        $currency = $isNigeria
            ? ($book->nigerian_price_currency ?: 'NGN')
            : ($book->international_price_currency ?: 'USD');

        if ($unitAmount === null || (float) $unitAmount <= 0) {
            return back()->withInput()->withErrors([
                'purchase_country' => 'International pricing is not configured for this book. Please contact the bookstore.',
            ]);
        }

        if (! config('services.paystack.secret_key')) {
            Log::error('Paystack checkout aborted: PAYSTACK_SECRET_KEY is not configured.');
            return back()->with('error', 'Payment is temporarily unavailable because Paystack is not configured. Please contact support.');
        }

        $amount = round((float) $unitAmount * (int) $validated['quantity'], 2);
        $reference = uniqid('book_');

        // Create a book order with a pending status
        $bookOrder = BookOrder::create([
            'name' => trim($user->first_name.' '.$user->last_name),
            'full_name' => trim($user->first_name.' '.$user->last_name) ?: $user->email,
            'email' => $user->email,
            'phone' => $validated['phone'] ?? null,
            'book_id' => $book->id,
            'quantity' => (int) $validated['quantity'],
            'amount' => $amount,
            'status' => 'pending',
            'paystack_reference' => $reference,
            'user_id' => $user->id,
            'purchase_country' => $validated['purchase_country'],
            'transaction_currency' => $currency,
            'license_region' => $isNigeria ? 'nigerian' : 'international',
            'order_reference' => $reference,
            'location' => $validated['location'] ?? null,
        ]);

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . config('services.paystack.secret_key'),
                'Content-Type' => 'application/json',
                'Cache-Control' => 'no-cache',
            ])->post('https://api.paystack.co/transaction/initialize', [
                'email' => $user->email,
                'amount' => (int) ($amount * 100), // Paystack expects amount in kobo
                'currency' => $currency,
                'reference' => $reference,
                'callback_url' => route('payment.callback'),
                'metadata' => [
                    'book_order_id' => $bookOrder->id,
                    'book_id' => $book->id,
                    'quantity' => (int) $validated['quantity'],
                    'name' => trim($user->first_name.' '.$user->last_name),
                    'phone' => $validated['phone'] ?? null,
                    'purchase_country' => $validated['purchase_country'],
                ]
            ]);

            $result = $response->json() ?? [];

            if ($response->successful() && ($result['status'] ?? false)) {
                // Redirect to Paystack payment page
                return Redirect::away($result['data']['authorization_url']);
            } else {
                // Log the error response from Paystack
                Log::error('Paystack initialization failed: ', $result);
                $bookOrder->update(['status' => 'failed']);
                return back()->with('error', 'We could not process your payment. Please try again later.');
            }
        } catch (\Exception $e) {
            Log::error('Payment failed to initialize: ' . $e->getMessage());
            $bookOrder->update(['status' => 'failed']);
            return back()->with('error', 'An unexpected error occurred. Please try again later.');
        }
    }

    /**
     * Obtain Paystack payment information
     *
     * @return \Illuminate\Http\Response
     */
    public function handleGatewayCallback(Request $request): Response|View
    {
        if (! config('services.paystack.secret_key')) {
            Log::error('Paystack callback aborted: PAYSTACK_SECRET_KEY is not configured.');
            return redirect()->route('home')->with('error', 'Payment verification is temporarily unavailable.');
        }

        $reference = $request->query('reference');

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . config('services.paystack.secret_key'),
            ])->get("https://api.paystack.co/transaction/verify/{$reference}");

            $result = $response->json() ?? [];

            if ($response->successful() && ($result['data']['status'] ?? null) === 'success') {
                $transaction = $result['data'];
                $metadata = $transaction['metadata'] ?? [];
                $bookOrder = BookOrder::where('paystack_reference', $reference)
                    ->whereKey($metadata['book_order_id'] ?? 0)
                    ->first();

                $paymentMatchesOrder = $bookOrder
                    && ($transaction['reference'] ?? null) === $bookOrder->paystack_reference
                    && (int) ($transaction['amount'] ?? 0) === (int) round((float) $bookOrder->amount * 100)
                    && strtoupper((string) ($transaction['currency'] ?? '')) === strtoupper((string) $bookOrder->transaction_currency);

                if ($paymentMatchesOrder) {
                    $bookOrder->update([
                        'status' => 'paid',
                        'paystack_reference' => $reference,
                        'order_reference' => $bookOrder->order_reference ?: $reference,
                    ]);

                    $book = Book::find($bookOrder->book_id);
                    $downloadLink = route('books.library');

                    // Send email with the book
                    try {
                        Log::info('Attempting to send book email to: ' . $bookOrder->email . ' for book: ' . $book->bk_title);
                        Mail::to($bookOrder->email)->send(new SendBook($bookOrder, $book, $downloadLink));
                        Log::info('Book email sent successfully to: ' . $bookOrder->email);
                    } catch (\Exception $e) {
                        Log::error('Failed to send book email: ' . $e->getMessage(), [
                            'exception' => $e,
                            'trace' => $e->getTraceAsString(),
                        ]);
                        // Don't fail the whole transaction if email fails, but log it.
                    }

                    return view('books.success', ['order' => $bookOrder, 'book' => $book, 'downloadLink' => $downloadLink]);
                } else {
                    Log::error('Paystack verification did not match a pending bookstore order.', ['reference' => $reference]);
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
}
