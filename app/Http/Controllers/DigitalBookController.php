<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookAccessLog;
use App\Models\BookOrder;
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

        return view('books.library', compact('orders'));
    }

    public function reader(Request $request, Book $book)
    {
        $order = $this->entitledOrder($request, $book);

        if (! $order) {
            return redirect()->route('books.index')->with('error', 'You do not have an active licence for this book.');
        }

        $path = $this->resolvePrivateFile($book);
        $isPdf = $path && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf';
        $fileUrl = $path ? route('books.file', $book) : null;

        $this->logAccess($request, $book, $order, 'reader_opened');

        return view('books.reader', compact('book', 'isPdf', 'fileUrl'));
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

    public function file(Request $request, Book $book)
    {
        $order = $this->entitledOrder($request, $book);
        if (! $order) {
            return redirect()->route('books.index')->with('error', 'You must purchase this book before reading it online.');
        }

        $path = $this->resolvePrivateFile($book);
        if (! $path) {
            abort(404, 'Book file not found.');
        }

        $this->logAccess($request, $book, $order, 'file_accessed');
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $contentType = $extension === 'pdf' ? 'application/pdf' : 'application/octet-stream';
        $filename = Str::slug($book->bk_title).'.'.$extension;
        $stream = Storage::disk('local')->readStream($path);
        if ($stream === false) {
            abort(404, 'Book file not found.');
        }

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-cache, must-revalidate',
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
