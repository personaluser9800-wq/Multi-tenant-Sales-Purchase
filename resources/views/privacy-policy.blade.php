<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Privacy Policy | LedgerApp</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 text-slate-800">
    <main class="mx-auto max-w-4xl px-4 py-10 sm:px-6">
        <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-indigo-600">LedgerApp</p>
            <h1 class="mt-3 text-3xl font-semibold text-slate-900">Privacy Policy</h1>
            <div class="mt-6 space-y-5 text-sm leading-6 text-slate-700">
                <p>Tenants own the business data they enter into LedgerApp, including parties, accounts, sales, purchases, payments, employees, inventory, restaurant records, and reports derived from those records.</p>
                <p>LedgerApp processes tenant data to operate the application, provide support, maintain security, calculate invoices, and keep the service available.</p>
                <p>The app company may preserve, disclose, or provide tenant data only when required to comply with government requests, courts, regulators, tax authorities, auditors, law-enforcement agencies, or other legal obligations.</p>
                <p>Tenants are responsible for the legality and accuracy of transactions entered into the system. Illegal activity, including transactions involving illegal substances or other prohibited conduct, may result in the tenant being blocked with a visible reason.</p>
                <p>When a tenant is blocked or expires, access may be limited to renewal, payment, and policy pages until the account is restored by the super admin.</p>
            </div>
            <div class="mt-8">
                <a href="{{ auth()->check() ? route('billing.index') : route('login') }}" class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Back</a>
            </div>
        </article>
    </main>
</body>
</html>
