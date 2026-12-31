<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BookController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $books = Book::where('bk_stat', true)->latest()->get();
        $ownedBookIds = auth()->check()
            ? BookOrder::where('user_id', auth()->id())
                ->paid()
                ->whereNull('revoked_at')
                ->pluck('book_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        return view('books.index', compact('books', 'ownedBookIds'));
    }

    /**
     * Display a listing of the resource for admin.
     */
    public function adminIndex()
    {
        $books = Book::latest()->get();
        return view('admin.books.index', compact('books'));
    }

    /**
     * Display the specified resource for admin.
     */
    public function adminShow(Book $book)
    {
        $orders = BookOrder::where('book_id', $book->id)->latest()->get();
        return view('admin.books.show', compact('book', 'orders'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('admin.books.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'bk_title' => 'required|string|max:255',
            'bk_desc' => 'nullable|string',
            'bk_amount' => 'nullable|numeric|min:0',
            'nigerian_price_currency' => 'nullable|string|alpha|size:3',
            'international_price' => 'nullable|numeric|min:0',
            'international_price_currency' => 'nullable|string|alpha|size:3',
            'bk_stat' => 'required|boolean',
            'bk_img' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            'bk_link' => 'nullable|file|mimes:pdf,epub,mobi|max:100240', // 100MB max
        ]);

        $validated['nigerian_price_currency'] = strtoupper($validated['nigerian_price_currency'] ?? 'NGN');
        $validated['international_price_currency'] = strtoupper($validated['international_price_currency'] ?? 'USD');
        unset($validated['bk_img'], $validated['bk_link']);

        $book = new Book($validated);

        if ($request->hasFile('bk_img')) {
            $imagePath = $request->file('bk_img')->storePublicly('books', 'public');
            if (! $imagePath) {
                return back()->withInput()->withErrors(['bk_img' => 'The book image could not be saved. Please try again.']);
            }
            $book->bk_img = basename($imagePath);
        }

        if ($request->hasFile('bk_link')) {
            $fileName = time().'.'.$request->bk_link->extension();
            Storage::disk('local')->putFileAs('private/books', $request->file('bk_link'), $fileName);
            $book->bk_link = $fileName;
            $book->private_file = 'private/books/'.$fileName;
        }

        $book->save();

        return redirect()->route('admin.books.edit', $book)
            ->with('success', 'Book created successfully. Review its details and regional licensing settings below.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Book $book)
    {
        $hasActivePurchase = auth()->check()
            && $book->hasActivePurchaseFor((int) auth()->id());

        return view('books.show', compact('book', 'hasActivePurchase'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Book $book)
    {
        return view('admin.books.edit', compact('book'));
    }

    /**
     * Show the checkout form for a book.
     */
    public function showCheckoutForm(Book $book)
    {
        if ($book->hasActivePurchaseFor((int) auth()->id())) {
            return redirect()->route('books.reader', $book);
        }

        $userId = (int) auth()->id();
        $orderNeedsReview = BookOrder::where('book_id', $book->id)
            ->where('user_id', $userId)
            ->where('status', 'review')
            ->exists();
        if ($orderNeedsReview) {
            return redirect()->route('books.show', $book)
                ->with('error', 'Your previous payment needs support review. No new payment was started.');
        }

        $pendingOrder = BookOrder::where('book_id', $book->id)
            ->where('user_id', $userId)
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        if (! $pendingOrder && (float) $book->bk_amount <= 0 && (float) $book->international_price <= 0) {
            return redirect()->route('books.show', $book);
        }

        $purchaseCountry = $pendingOrder?->purchase_country ?: old('purchase_country', request('purchase_country', 'Nigeria'));
        $isNigeria = in_array(strtolower(trim($purchaseCountry)), ['nigeria', 'ng'], true);
        $unitAmount = $isNigeria ? $book->bk_amount : $book->international_price;
        $currency = $isNigeria
            ? ($book->nigerian_price_currency ?: 'NGN')
            : ($book->international_price_currency ?: 'USD');
        if ($pendingOrder) {
            $unitAmount = (float) $pendingOrder->amount / max(1, (int) $pendingOrder->quantity);
            $currency = $pendingOrder->transaction_currency;
        }
        $customerName = trim(auth()->user()->first_name.' '.auth()->user()->last_name);
        $paymentMethods = [
            'paystack' => (bool) config('services.paystack.secret_key'),
            'stripe' => (bool) config('services.stripe.secret'),
            'paypal' => (bool) config('services.paypal.client_id') && (bool) config('services.paypal.client_secret'),
        ];
        if ($pendingOrder && array_key_exists($pendingOrder->payment_provider, $paymentMethods)) {
            $paymentMethods[$pendingOrder->payment_provider] = true;
        }

        return view('books.checkout', compact(
            'book',
            'purchaseCountry',
            'unitAmount',
            'currency',
            'pendingOrder',
            'customerName',
            'paymentMethods'
        ));
    }

    /**
     * Handle the submission of the checkout form and initiate payment.
     */
    public function initiatePayment(Request $request, Book $book)
    {
        $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:255',
        ]);

        // Create the book order
        $order = BookOrder::create([
            'book_id' => $book->id,
            'user_id' => auth()->id(),
            'full_name' => $request->full_name,
            'email' => $request->email,
            'phone' => $request->phone,
            'location' => $request->location,
            'amount' => $book->bk_amount,
            'status' => 'pending',
            'paystack_reference' => 'temp_ref_' . time(), // Temporary reference
        ]);

        // In the next step, we will redirect to Paystack.
        // For now, let's just return a success message.
        return back()->with('success', 'Your order has been placed. You will be redirected to payment.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Book $book)
    {
        $validated = $request->validate([
            'bk_title' => 'required|string|max:255',
            'bk_desc' => 'nullable|string',
            'bk_amount' => 'nullable|numeric|min:0',
            'bk_stat' => 'required|boolean',
            'bk_img' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            'bk_link' => 'nullable|file|mimes:pdf,epub,mobi|max:10240', // 10MB max
        ]);

        unset($validated['bk_img'], $validated['bk_link']);
        $book->fill($validated);

        $previousStoredImage = $book->bk_img ? 'books/'.basename($book->bk_img) : null;
        if ($request->hasFile('bk_img')) {
            $imagePath = $request->file('bk_img')->storePublicly('books', 'public');
            if (! $imagePath) {
                return back()->withInput()->withErrors(['bk_img' => 'The book image could not be saved. Please try again.']);
            }
            $book->bk_img = basename($imagePath);
        }

        if ($request->hasFile('bk_link')) {
            if ($book->private_file) {
                Storage::disk('local')->delete($book->private_file);
            }
            $fileName = time().'.'.$request->bk_link->extension();
            Storage::disk('local')->putFileAs('private/books', $request->file('bk_link'), $fileName);
            $book->bk_link = $fileName;
            $book->private_file = 'private/books/'.$fileName;
        }

        $book->save();

        if ($request->hasFile('bk_img') && $previousStoredImage && Storage::disk('public')->exists($previousStoredImage)) {
            Storage::disk('public')->delete($previousStoredImage);
        }

        return redirect()->route('admin.books.edit', $book)
            ->with('success', 'Book details updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Book $book)
    {
        $book->delete();
        return redirect()->route('admin.books.index')->with('success', 'Book deleted successfully.');
    }

    /**
     * Handle the purchase of a book.
     */
    public function purchase(Request $request, Book $book)
    {
        // Only allow download if the book is free.
        if ($book->bk_amount > 0) {
            return redirect()->route('books.checkout', $book)->with('error', 'This book is not free.');
        }

        $book->increment('bk_down_count');

        if ($book->bk_link && file_exists(public_path('books/files/' . $book->bk_link))) {
            return response()->download(public_path('books/files/' . $book->bk_link));
        }

        // if no file, redirect back with error
        return back()->with('error', 'Book file not found.');
    }
}
