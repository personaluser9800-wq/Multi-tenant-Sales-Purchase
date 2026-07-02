@extends('layouts.app')

@section('content')
    <div class="app-page space-y-6">
        <div class="app-panel mx-auto max-w-2xl rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="app-page-heading">
            <h1 class="app-page-title text-2xl font-semibold text-gray-900">Edit Employee</h1>
            <p class="app-page-subtitle text-sm text-gray-500">Update employee party details and salary without leaving the form.</p>
        </div>

        <form method="POST" action="{{ route('employees.update', $employee) }}" class="mt-6 space-y-4">
            @csrf
            @method('PATCH')
            @include('partials.return-url-input', ['returnUrl' => request('return_url')])

            @include('employees._form', ['employee' => $employee])

            <div class="flex items-center justify-end gap-3">
                <a href="{{ request('return_url', route('employees.show', $employee)) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</a>
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Update Employee</button>
            </div>
        </form>
        </div>
    </div>
@endsection
