@extends('layouts.app')

@section('content')
    <div class="app-page space-y-6">
        <div class="app-panel mx-auto max-w-2xl rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="app-page-heading">
            <h1 class="app-page-title text-2xl font-semibold text-gray-900">Create Employee</h1>
            <p class="app-page-subtitle text-sm text-gray-500">Create an employee with party details and a base salary in one flow.</p>
        </div>

        <form method="POST" action="{{ route('employees.store') }}" class="mt-6 space-y-4">
            @csrf

            @include('employees._form', ['employee' => null])

            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('employees.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</a>
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Save Employee</button>
            </div>
        </form>
        </div>
    </div>
@endsection
