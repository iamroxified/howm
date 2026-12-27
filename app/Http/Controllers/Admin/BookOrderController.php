<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookOrder;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BookOrderController extends Controller
{
    public function index()
    {
        $bookOrdersQuery = BookOrder::latest();

        if (request()->has('status') && request('status') != '') {
            $bookOrdersQuery->where('status', request('status'));
        }

        $bookOrders = $bookOrdersQuery->get();
        return view('admin.book_orders.index', compact('bookOrders'));
    }

    public function destroy(BookOrder $bookOrder): RedirectResponse
    {
        if (! in_array($bookOrder->status, ['pending', 'failed', 'abandoned'], true)) {
            return redirect()->route('admin.book_orders.index')->with('book_order_action', [
                'message' => 'Only pending, failed, or abandoned orders can be deleted. Paid purchase records are retained.',
                'type' => 'danger',
            ]);
        }

        $bookOrder->delete();

        return redirect()->route('admin.book_orders.index')->with('book_order_action', [
            'message' => 'Book order deleted.',
            'type' => 'success',
        ]);
    }

    public function requery(BookOrder $bookOrder)
    {
        if ($bookOrder->payment_provider !== 'paystack' || ! $bookOrder->paystack_reference) {
            return $this->requeryFeedback('This order has no Paystack reference to verify.', 'danger');
        }

        if (in_array($bookOrder->status, ['paid', 'success'], true)) {
            return $this->requeryFeedback('This payment is already verified. Requery is no longer needed.', 'success');
        }

        if (! config('services.paystack.secret_key')) {
            Log::error('Paystack requery aborted because PAYSTACK_SECRET_KEY is not configured.', [
                'book_order_id' => $bookOrder->id,
            ]);

            return $this->requeryFeedback('Paystack verification is not configured on the server. The order remains pending; contact support and do not retry payment.', 'danger');
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . config('services.paystack.secret_key'),
            ])->get("https://api.paystack.co/transaction/verify/{$bookOrder->paystack_reference}");

            $result = $response->json();
            if (! $response->successful()) {
                Log::error('Paystack requery request was rejected.', [
                    'book_order_id' => $bookOrder->id,
                    'http_status' => $response->status(),
                ]);

                return $this->requeryFeedback("Paystack could not verify this order (HTTP {$response->status()}). The order remains pending; contact support and do not retry payment.", 'danger');
            }

            $transaction = is_array($result) && is_array($result['data'] ?? null)
                ? $result['data']
                : [];
            $providerStatus = $transaction['status'] ?? null;
            $normalizedStatus = match ($providerStatus) {
                'success' => 'paid',
                'failed' => 'failed',
                'abandoned' => 'abandoned',
                'pending' => 'pending',
                default => null,
            };
            $referenceMatches = ($transaction['reference'] ?? null) === $bookOrder->paystack_reference;
            $requestedAmount = $transaction['requested_amount'] ?? $transaction['amount'] ?? 0;
            $amountMatches = (int) $requestedAmount === (int) round((float) $bookOrder->amount * 100);
            $currencyMatches = strtoupper((string) ($transaction['currency'] ?? '')) === strtoupper((string) $bookOrder->transaction_currency);
            $paymentMatchesOrder = $providerStatus !== 'success' || ($referenceMatches && $amountMatches && $currencyMatches);

            if ($response->successful() && $normalizedStatus && $paymentMatchesOrder) {
                $duplicatePayment = DB::transaction(function () use ($bookOrder, $normalizedStatus) {
                    Book::query()->lockForUpdate()->findOrFail($bookOrder->book_id);
                    $lockedOrder = BookOrder::query()->lockForUpdate()->findOrFail($bookOrder->id);

                    if ($normalizedStatus === 'paid' && $lockedOrder->hasOtherActivePurchase()) {
                        $lockedOrder->update(['status' => 'review', 'checkout_url' => null]);

                        return true;
                    }

                    $lockedOrder->status = $normalizedStatus;
                    if ($normalizedStatus !== 'pending') {
                        $lockedOrder->checkout_url = null;
                    }
                    $lockedOrder->save();

                    return false;
                });

                if ($duplicatePayment) {
                    Log::warning('Paystack verified a duplicate purchase for a book the customer already owns.', [
                        'book_order_id' => $bookOrder->id,
                    ]);

                    return $this->requeryFeedback('Paystack confirms payment, but another active paid order already exists for this book. This order needs support review; do not pay again.', 'danger');
                }

                $message = match ($normalizedStatus) {
                    'paid' => "Payment verified. The book is now available in the customer's library.",
                    'pending' => 'Paystack still reports this payment as pending. The book has not been unlocked.',
                    default => "Paystack reports this payment as {$normalizedStatus}. The book has not been unlocked.",
                };

                return $this->requeryFeedback($message, $normalizedStatus === 'paid' ? 'success' : 'warning');
            }

            if (! $paymentMatchesOrder) {
                Log::error('Paystack reports success but the transaction does not match the local order.', [
                    'book_order_id' => $bookOrder->id,
                    'reference_matches' => $referenceMatches,
                    'amount_matches' => $amountMatches,
                    'currency_matches' => $currencyMatches,
                ]);

                $mismatchedFields = [];
                if (! $referenceMatches) {
                    $mismatchedFields[] = 'reference';
                }
                if (! $amountMatches) {
                    $mismatchedFields[] = 'amount';
                }
                if (! $currencyMatches) {
                    $mismatchedFields[] = 'currency';
                }

                $bookOrder->update(['status' => 'review', 'checkout_url' => null]);

                return $this->requeryFeedback(
                    'Paystack reports success, but the following order details do not match: '.implode(', ', $mismatchedFields).'. The order is on hold for manual review; no new payment should be started.',
                    'danger'
                );
            }

            Log::error('Paystack requery response did not contain a recognized transaction status.', [
                'book_order_id' => $bookOrder->id,
                'status' => $providerStatus,
            ]);

            return $this->requeryFeedback('Paystack returned no recognized transaction status. The order remains pending; contact support.', 'danger');
        } catch (\Exception $e) {
            Log::error('Paystack requery error.', [
                'book_order_id' => $bookOrder->id,
                'message' => $e->getMessage(),
            ]);

            return $this->requeryFeedback('Could not contact Paystack to verify this order. It remains pending; contact support and do not retry payment.', 'danger');
        }
    }

    private function requeryFeedback(string $message, string $type): RedirectResponse
    {
        return back()->with('book_order_requery', [
            'message' => $message,
            'type' => $type,
        ]);
    }
}
