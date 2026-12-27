<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookOrder;
use Illuminate\Http\Request;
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

    public function requery(BookOrder $bookOrder)
    {
        if ($bookOrder->payment_provider !== 'paystack' || ! $bookOrder->paystack_reference) {
            return back()->with('error', 'This book order has no Paystack reference.');
        }

        if (in_array($bookOrder->status, ['paid', 'success'], true)) {
            return back()->with('success', 'This payment is already verified. Requery is no longer needed.');
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . config('services.paystack.secret_key'),
            ])->get("https://api.paystack.co/transaction/verify/{$bookOrder->paystack_reference}");

            $result = $response->json();

            $transaction = $result['data'] ?? [];
            $providerStatus = $transaction['status'] ?? null;
            $normalizedStatus = match ($providerStatus) {
                'success' => 'paid',
                'failed' => 'failed',
                'abandoned' => 'abandoned',
                'pending' => 'pending',
                default => null,
            };
            $paymentMatchesOrder = $providerStatus !== 'success'
                || (
                    ($transaction['reference'] ?? null) === $bookOrder->paystack_reference
                    && (int) ($transaction['amount'] ?? 0) === (int) round((float) $bookOrder->amount * 100)
                    && strtoupper((string) ($transaction['currency'] ?? '')) === strtoupper((string) $bookOrder->transaction_currency)
                );

            if ($response->successful() && $normalizedStatus && $paymentMatchesOrder) {
                $bookOrder->status = $normalizedStatus;
                $bookOrder->save();
                return back()->with('success', $normalizedStatus === 'paid'
                    ? "Payment verified. The book is now available in the customer's library."
                    : 'Transaction status updated successfully.');
            } else {
                Log::error('Paystack requery failed or did not match the book order.', [
                    'book_order_id' => $bookOrder->id,
                    'status' => $providerStatus,
                    'reference_matches' => ($transaction['reference'] ?? null) === $bookOrder->paystack_reference,
                    'amount_matches' => (int) ($transaction['amount'] ?? 0) === (int) round((float) $bookOrder->amount * 100),
                    'currency_matches' => strtoupper((string) ($transaction['currency'] ?? '')) === strtoupper((string) $bookOrder->transaction_currency),
                ]);
                return back()->with('error', 'Failed to update transaction status.');
            }
        } catch (\Exception $e) {
            Log::error('Paystack requery error: ' . $e->getMessage());
            return back()->with('error', 'An unexpected error occurred.');
        }
    }
}
