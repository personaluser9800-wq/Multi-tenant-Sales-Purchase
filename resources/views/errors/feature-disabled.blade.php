@extends('layouts.app')

@section('content')
    <div class="rounded-xl border border-amber-200 bg-white p-6 shadow-sm">
        <h1 class="text-2xl font-semibold text-gray-900">Module not enabled</h1>
        <p class="mt-2 text-sm text-amber-700">{{ $message }}</p>
    </div>
@endsection
