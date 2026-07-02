# UI, Auth, Navigation

Load for Blade layout, auth views, navigation, quick-entry widgets, or frontend asset behavior.

## Key Files
- Layout: `resources/views/layouts/app.blade.php`, `resources/views/super-admin/layout.blade.php`
- Navigation: `resources/views/partials/navigation-links.blade.php`, `partials/nav-icon.blade.php`
- Auth: `app/Http/Controllers/Auth/`, `resources/views/auth/`, `resources/views/super-admin/auth/`
- Forms: `app/Http/Requests/`, `resources/views/partials/*entry*.blade.php`, `partials/password-input.blade.php`
- Assets: `resources/css/app.css`, `resources/js/app.js`, `public/css/layout.css`, `public/js/layout.js`
- Tests: `PasswordVisibilityToggleTest.php`, `QuickAccessStandardizationTest.php`, `ListStatePreservationTest.php`, `RegisterFlowTest.php`

## Invariants
- The app is server-rendered Blade with Laravel routes and FormRequest validation.
- Keep validation/normalization in FormRequest classes; controllers should stay workflow-focused.
- Navigation must respect tenant feature modules and user role visibility.
- Super-admin UI is separate from tenant app UI.
- Password fields use the shared partial and JS behavior covered by tests.
- Preserve list filters, pagination state, and return URL hidden inputs where existing views use them.
- Generated assets under `public/build/` are not source context; use `resources/` and `public/css|js` sources first.

## Change Checklist
- For frontend changes, run or add focused feature tests around rendered HTML and route behavior.
- For Blade partial changes, search every include: `rg -n "partial-name|@include|@props" resources/views`.
- For auth changes, check tenant user and super-admin flows separately.
