<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookAccessLog;
use App\Models\BookOrder;
use App\Models\BookReadingSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DigitalBookController extends Controller
{
    public function library(Request $request)
    {
        $orders = BookOrder::with('book')
            ->where('user_id', $request->user()->id)
            ->paid()
            ->whereNull('revoked_at')
            ->latest()
            ->paginate(12);

        $sessions = BookReadingSession::with('book')
            ->where('user_id', $request->user()->id)
            ->whereNull('terminated_at')
            ->latest()
            ->limit(20)
            ->get();

        return view('books.library', compact('orders', 'sessions'));
    }

    public function reader(Request $request, Book $book)
    {
        $order = $this->entitledOrder($request, $book);

        if (! $order) {
            return redirect()->route('books.index')->with('error', 'You do not have an active licence for this book.');
        }

        $activeSessions = BookReadingSession::where('user_id', $request->user()->id)
            ->where('book_id', $book->id)
            ->whereNull('terminated_at')
            ->count();

        if ($activeSessions >= $book->max_simultaneous_sessions) {
            $existing = BookReadingSession::where('user_id', $request->user()->id)
                ->where('book_id', $book->id)
                ->whereNull('terminated_at')
                ->latest()
                ->first();
            if ($existing) {
                $existing->update([
                    'terminated_at' => now(),
                    'last_activity_at' => now(),
                ]);
            }
        }

        $session = BookReadingSession::create([
            'id' => (string) Str::uuid(),
            'user_id' => $request->user()->id,
            'book_id' => $book->id,
            'book_order_id' => $order->id,
            'ip_address' => $request->ip(),
            'country' => $request->header('CF-IPCountry') ?: $request->header('X-Country'),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'last_activity_at' => now(),
        ]);

        $this->logAccess($request, $book, $order, 'reader_opened', $session->id);

        $watermark = implode(' | ', array_filter([
            trim(($request->user()->first_name ?? '').' '.($request->user()->last_name ?? '')) ?: $request->user()->email,
            $request->user()->email,
            $order->paystack_reference ?: $order->order_reference,
            optional($order->created_at)->format('Y-m-d'),
            'Licensed to this purchaser. Unauthorised redistribution is prohibited.',
        ]));

        $accessUrl = URL()->temporarySignedRoute(
            'books.access',
            now()->addMinutes(10),
            ['book' => $book->id, 'session' => $session->id]
        );

        return view('books.reader', compact('book', 'order', 'session', 'watermark', 'accessUrl'));
    }

    public function download(Request $request, Book $book)
    {
        $order = $this->entitledOrder($request, $book);
        if (! $order) {
            return redirect()->route('books.index')->with('error', 'You do not have an active licence to download this book.');
        }

        $path = $this->resolvePrivateFile($book);
        if (! $path) {
            abort(404, 'Book file not found.');
        }

        $this->logAccess($request, $book, $order, 'file_downloaded');
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $filename = Str::slug($book->bk_title).($extension ? '.'.$extension : '');

        return Storage::disk('local')->download($path, $filename, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function access(Request $request, Book $book, string $session)
    {
        $readingSession = BookReadingSession::whereKey($session)
            ->where('user_id', $request->user()->id)
            ->where('book_id', $book->id)
            ->whereNull('terminated_at')
            ->firstOrFail();

        $order = $this->entitledOrder($request, $book);
        if (! $order) {
            abort(403);
        }

        $readingSession->update(['last_activity_at' => now()]);
        $this->logAccess($request, $book, $order, 'file_accessed', $session);

        $path = $this->resolvePrivateFile($book);
        if (! $path) {
            abort(404, 'Protected book file not found.');
        }

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function terminate(Request $request, BookReadingSession $session)
    {
        abort_unless($session->user_id === $request->user()->id, 403);
        $session->update(['terminated_at' => now()]);
        $this->logAccess($request, $session->book, null, 'session_terminated', $session->id);
        return back()->with('success', 'Reading session terminated.');
    }

    public function audit(Request $request)
    {
        $logs = BookAccessLog::with(['user', 'book', 'order'])
            ->latest()
            ->paginate(50);
        $sessions = BookReadingSession::with(['user', 'book'])->latest()->limit(100)->get();
        return view('admin.books.security', compact('logs', 'sessions'));
    }

    public function revoke(BookOrder $order)
    {
        $order->update(['revoked_at' => now()]);
        BookReadingSession::where('book_order_id', $order->id)
            ->whereNull('terminated_at')
            ->update(['terminated_at' => now()]);
        return back()->with('success', 'Digital licence revoked.');
    }

    public function updatePolicy(Request $request, Book $book)
    {
        $validated = $request->validate([
            'regional_licensing_enabled' => 'boolean',
            'international_price' => 'nullable|numeric|min:0',
            'international_price_currency' => 'required|string|size:3',
            'nigerian_price_currency' => 'required|string|size:3',
            'max_devices' => 'required|integer|min:1|max:100',
            'max_simultaneous_sessions' => 'required|integer|min:1|max:20',
        ]);
        $validated['international_price_currency'] = strtoupper($validated['international_price_currency']);
        $validated['nigerian_price_currency'] = strtoupper($validated['nigerian_price_currency']);
        $book->update($validated);
        return back()->with('success', 'Regional licensing policy updated.');
    }

    private function entitledOrder(Request $request, Book $book): ?BookOrder
    {
        return BookOrder::where('book_id', $book->id)
            ->where('user_id', $request->user()->id)
            ->paid()
            ->whereNull('revoked_at')
            ->latest()
            ->first();
    }

    private function resolvePrivateFile(Book $book): ?string
    {
        $path = $book->private_file;
        if (! $path && $book->bk_link) {
            $legacyPath = public_path('books/files/'.basename($book->bk_link));
            if (is_file($legacyPath)) {
                $path = 'private/books/'.basename($book->bk_link);
                Storage::disk('local')->makeDirectory('private/books');
                Storage::disk('local')->put($path, file_get_contents($legacyPath));
                $book->update(['private_file' => $path]);
            }
        }

        return $path && Storage::disk('local')->exists($path) ? $path : null;
    }

    private function logAccess(Request $request, Book $book, ?BookOrder $order, string $event, ?string $sessionId = null): void
    {
        BookAccessLog::create([
            'user_id' => $request->user()?->id,
            'book_id' => $book->id,
            'book_order_id' => $order?->id,
            'event' => $event,
            'ip_address' => $request->ip(),
            'country' => $request->header('CF-IPCountry') ?: $request->header('X-Country'),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'session_id' => $sessionId,
        ]);
    }
}
