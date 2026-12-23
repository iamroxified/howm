@extends('layouts.app')

@section('title', 'Digital Book Security Report')

@section('content')
<div class="container py-5">
    <h1>Digital Book Security Report</h1>
    <h2 class="h4 mt-4">Access history</h2>
    <div class="table-responsive">
        <table class="table table-striped">
            <thead><tr><th>User</th><th>Book</th><th>Event</th><th>IP</th><th>Country</th><th>Time</th></tr></thead>
            <tbody>
            @foreach($logs as $log)
                <tr>
                    <td>{{ $log->user?->email ?? 'Guest' }}</td>
                    <td>{{ $log->book?->bk_title }}</td>
                    <td>{{ $log->event }}</td>
                    <td>{{ $log->ip_address }}</td>
                    <td>{{ $log->country }}</td>
                    <td>{{ $log->created_at }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $logs->links() }}

    <h2 class="h4 mt-4">Reading sessions</h2>
    <div class="table-responsive">
        <table class="table table-striped">
            <thead><tr><th>User</th><th>Book</th><th>IP</th><th>Country</th><th>Status</th></tr></thead>
            <tbody>
            @foreach($sessions as $session)
                <tr>
                    <td>{{ $session->user?->email }}</td>
                    <td>{{ $session->book?->bk_title }}</td>
                    <td>{{ $session->ip_address }}</td>
                    <td>{{ $session->country }}</td>
                    <td>{{ $session->terminated_at ? 'Terminated' : 'Active' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
