@extends('layouts.app')

@section('content')
    @php
        $statusBadgeClasses = [
            \App\Models\RestaurantOrder::STATUS_PENDING => 'bg-slate-100 text-slate-700',
            \App\Models\RestaurantOrder::STATUS_PREPARING => 'bg-amber-100 text-amber-700',
            \App\Models\RestaurantOrder::STATUS_READY => 'bg-emerald-100 text-emerald-700',
            \App\Models\RestaurantOrder::STATUS_SERVED => 'bg-indigo-100 text-indigo-700',
            \App\Models\RestaurantOrder::STATUS_CANCELLED => 'bg-rose-100 text-rose-700',
        ];
    @endphp

    <div class="app-page -mx-4 space-y-3 sm:-mx-6 xl:-mx-8">
        <div class="px-4 sm:px-6 xl:px-8">
            <div class="app-page-header flex items-end justify-between gap-4">
                <div class="app-page-heading">
                    <h1 class="app-page-title text-2xl font-semibold text-gray-900">Kitchen</h1>
                    <p class="app-page-subtitle text-sm text-gray-500">View active table orders and update the kitchen workflow line by line.</p>
                </div>
                <div class="app-page-actions">
                    <a href="{{ route('restaurant.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Back to Restaurant</a>
                </div>
            </div>
        </div>

        <div id="restaurant-kitchen-feedback" class="hidden px-4 sm:px-6 xl:px-8"></div>

        <section class="px-4 sm:px-6 xl:px-8">
            <div class="restaurant-kitchen-shell">
                <div id="restaurant-kitchen-orders-body" class="restaurant-kitchen-list">
                    @forelse ($orders as $order)
                        <article id="restaurant-kitchen-order-row-{{ $order->id }}" class="restaurant-ticket-card" data-kitchen-order-row="{{ $order->id }}">
                            <div class="restaurant-ticket-layout">
                                <div class="restaurant-ticket-summary restaurant-ticket-summary--kitchen">
                                    <div class="restaurant-ticket-field">
                                        <span class="restaurant-ticket-label">{{ $order->customer ? 'Customer' : 'Table' }}</span>
                                        <span class="restaurant-ticket-value">
                                            @if ($order->customer)
                                                {{ $order->customer->displayName() }}
                                            @elseif ($order->table)
                                                {{ $order->table->displayName() }}
                                            @elseif ($order->restaurant_customer_id)
                                                Deleted Customer
                                            @else
                                                Deleted Table
                                            @endif
                                        </span>
                                    </div>
                                    <div class="restaurant-ticket-field restaurant-ticket-field--wide">
                                        <span class="restaurant-ticket-label">Item</span>
                                        <span class="restaurant-ticket-value">{{ $order->item?->name ?? 'Unknown Item' }}</span>
                                    </div>
                                    <div class="restaurant-ticket-field">
                                        <span class="restaurant-ticket-label">Qty</span>
                                        <span class="restaurant-ticket-value is-mono">{{ number_format((float) $order->qty, 4) }}</span>
                                    </div>
                                    <div class="restaurant-ticket-field restaurant-ticket-field--wide">
                                        <span class="restaurant-ticket-label">Note</span>
                                        <span class="restaurant-ticket-value is-muted">{{ $order->notes ?: '-' }}</span>
                                    </div>
                                    <div class="restaurant-ticket-field restaurant-ticket-field--wide">
                                        <span class="restaurant-ticket-label">Submitted</span>
                                        <span class="restaurant-ticket-value is-muted">{{ $order->created_at?->format('d M Y, h:i A') }}</span>
                                    </div>
                                </div>
                                <div class="restaurant-ticket-actions">
                                    <button
                                        type="button"
                                        class="restaurant-status-button restaurant-status-toggle rounded-full px-3 py-2 text-sm font-semibold {{ $statusBadgeClasses[$order->status] ?? 'bg-gray-100 text-gray-700' }}"
                                        data-kitchen-status-trigger
                                        data-order-id="{{ $order->id }}"
                                        data-current-status="{{ $order->status }}"
                                        aria-expanded="false"
                                        aria-controls="restaurant-kitchen-status-panel-{{ $order->id }}"
                                    >
                                        {{ ucfirst($order->status) }}
                                    </button>
                                    <div id="restaurant-kitchen-status-panel-{{ $order->id }}" class="restaurant-status-inline-panel" data-kitchen-status-panel="{{ $order->id }}" hidden>
                                        <p class="restaurant-status-inline-title">Update Status</p>
                                        <div class="restaurant-status-inline-grid" data-kitchen-status-options="{{ $order->id }}"></div>
                                    </div>
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="restaurant-order-empty" data-kitchen-empty-row>No active kitchen orders right now.</div>
                    @endforelse
                </div>
            </div>
        </section>

        <script>
            (() => {
                function initializeRestaurantKitchen() {
                    if (!window.axios) {
                        return;
                    }

                    const statusClasses = @json($statusBadgeClasses);
                    const orderStatuses = @json($orderStatuses);
                    const statusUpdateUrlTemplate = @json(route('restaurant.orders.status.update', ['restaurantOrder' => '__ORDER__']));
                    const csrfToken = @json(csrf_token());
                    const feedbackBox = document.getElementById('restaurant-kitchen-feedback');
                    let statusContext = null;

                    function escapeHtml(value) {
                        return String(value ?? '')
                            .replace(/&/g, '&amp;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;')
                            .replace(/"/g, '&quot;')
                            .replace(/'/g, '&#039;');
                    }

                    function showFeedback(message, type = 'success') {
                        if (!feedbackBox) {
                            return;
                        }

                        feedbackBox.className = 'px-4 sm:px-6 xl:px-8';
                        feedbackBox.innerHTML = `<div class="rounded-lg border px-3 py-2 text-sm ${
                            type === 'error'
                                ? 'border-red-200 bg-red-50 text-red-700'
                                : 'border-green-200 bg-green-50 text-green-700'
                        }">${escapeHtml(message)}</div>`;
                        feedbackBox.classList.remove('hidden');

                        window.clearTimeout(showFeedback.timeoutId);
                        showFeedback.timeoutId = window.setTimeout(() => {
                            feedbackBox.classList.add('hidden');
                        }, 2400);
                    }

                    function statusClass(status) {
                        return statusClasses[status] || 'bg-gray-100 text-gray-700';
                    }

                    function ensureEmptyState() {
                        const container = document.getElementById('restaurant-kitchen-orders-body');
                        if (!container) {
                            return;
                        }

                        const rows = container.querySelectorAll('[data-kitchen-order-row]');
                        let emptyRow = container.querySelector('[data-kitchen-empty-row]');

                        if (rows.length === 0 && !emptyRow) {
                            emptyRow = document.createElement('div');
                            emptyRow.setAttribute('data-kitchen-empty-row', '');
                            emptyRow.className = 'restaurant-order-empty';
                            emptyRow.textContent = 'No active kitchen orders right now.';
                            container.appendChild(emptyRow);
                        }

                        if (rows.length > 0 && emptyRow) {
                            emptyRow.remove();
                        }
                    }

                    function renderOptions(container) {
                        container.innerHTML = '';

                        orderStatuses.forEach((status) => {
                            const option = document.createElement('button');
                            option.type = 'button';
                            option.className = `restaurant-status-option ${status === statusContext.currentStatus ? 'is-current' : ''}`;
                            option.textContent = status.charAt(0).toUpperCase() + status.slice(1);
                            option.disabled = status === statusContext.currentStatus;
                            option.addEventListener('click', () => updateStatus(status));
                            container.appendChild(option);
                        });
                    }

                    function closeStatusPicker() {
                        if (statusContext?.trigger) {
                            statusContext.trigger.setAttribute('aria-expanded', 'false');
                        }

                        document.querySelectorAll('[data-kitchen-status-panel]').forEach((panel) => {
                            panel.hidden = true;
                            panel.querySelector('[data-kitchen-status-options]')?.replaceChildren();
                        });

                        statusContext = null;
                    }

                    function openStatusPicker(trigger) {
                        const orderId = String(trigger.dataset.orderId || '');
                        const panel = document.querySelector(`[data-kitchen-status-panel="${orderId}"]`);
                        const optionsContainer = panel?.querySelector(`[data-kitchen-status-options="${orderId}"]`);
                        const alreadyOpen = statusContext?.orderId === orderId && panel && !panel.hidden;

                        closeStatusPicker();

                        if (alreadyOpen || !orderId || !panel || !optionsContainer) {
                            return;
                        }

                        statusContext = {
                            orderId,
                            currentStatus: String(trigger.dataset.currentStatus || ''),
                            trigger,
                        };

                        renderOptions(optionsContainer);
                        panel.hidden = false;
                        trigger.setAttribute('aria-expanded', 'true');
                        panel.scrollIntoView({ block: 'nearest' });
                    }

                    async function updateStatus(status) {
                        if (!statusContext) {
                            return;
                        }

                        const url = statusUpdateUrlTemplate.replace('__ORDER__', statusContext.orderId);

                        try {
                            statusContext.trigger?.setAttribute('disabled', 'disabled');

                            const response = await window.axios.post(url, {
                                status,
                            }, {
                                headers: {
                                    Accept: 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                },
                            });

                            const order = response.data.order;
                            const row = document.getElementById(`restaurant-kitchen-order-row-${order.id}`);

                            if (!order.is_active) {
                                row?.remove();
                                ensureEmptyState();
                            } else if (row) {
                                const trigger = row.querySelector('[data-kitchen-status-trigger]');
                                if (trigger) {
                                    trigger.dataset.currentStatus = order.status;
                                    trigger.className = `restaurant-status-button restaurant-status-toggle rounded-full px-3 py-2 text-sm font-semibold ${statusClass(order.status)}`;
                                    trigger.textContent = order.status_label;
                                }
                            }

                            closeStatusPicker();
                            showFeedback(response.data.message || 'Restaurant order status updated successfully.');
                        } catch (error) {
                            showFeedback(error?.response?.data?.message || 'Could not update restaurant order status.', 'error');
                        } finally {
                            statusContext?.trigger?.removeAttribute('disabled');
                        }
                    }

                    document.addEventListener('click', (event) => {
                        const trigger = event.target.closest('[data-kitchen-status-trigger]');
                        if (trigger) {
                            event.preventDefault();
                            openStatusPicker(trigger);
                            return;
                        }

                        if (statusContext && !event.target.closest('[data-kitchen-status-panel]')) {
                            closeStatusPicker();
                        }
                    });

                    document.addEventListener('keydown', (event) => {
                        if (event.key === 'Escape') {
                            closeStatusPicker();
                        }
                    });
                }

                function bootstrapRestaurantKitchen() {
                    initializeRestaurantKitchen();
                }

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', bootstrapRestaurantKitchen, { once: true });
                } else {
                    bootstrapRestaurantKitchen();
                }
            })();
        </script>
    </div>
@endsection
