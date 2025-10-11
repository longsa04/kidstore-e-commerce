(() => {
    const NUMBER_FORMATTERS = {
        integer: new Intl.NumberFormat(undefined, { maximumFractionDigits: 0 }),
        number: new Intl.NumberFormat(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 }),
        currency: new Intl.NumberFormat(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
    };
    const DATE_FORMATTERS = {
        short: new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric', year: 'numeric' }),
        long: new Intl.DateTimeFormat(undefined, {
            month: 'long',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true,
        }),
    };
    const STATUS_ORDER = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

    function setupNavigationRefresh() {
        const forceReload = () => {
            if (document.visibilityState === 'visible') {
                window.location.reload();
                return;
            }
            const handleVisibility = () => {
                document.removeEventListener('visibilitychange', handleVisibility);
                window.location.reload();
            };
            document.addEventListener('visibilitychange', handleVisibility);
        };

        const isBackNavigation = () => {
            if (typeof window.performance !== 'object') {
                return false;
            }
            if (typeof window.performance.getEntriesByType === 'function') {
                const entries = window.performance.getEntriesByType('navigation');
                if (entries && entries.length > 0) {
                    return entries[0].type === 'back_forward';
                }
            }
            if (window.performance.navigation) {
                const nav = window.performance.navigation;
                const BACK_FORWARD = typeof nav.TYPE_BACK_FORWARD === 'number' ? nav.TYPE_BACK_FORWARD : 2;
                return nav.type === BACK_FORWARD;
            }
            return false;
        };

        if (isBackNavigation()) {
            forceReload();
            return;
        }

        window.addEventListener('pageshow', event => {
            if (event.persisted || isBackNavigation()) {
                forceReload();
            }
        });
    }
    setupNavigationRefresh();

    function setupConfirmHandlers() {
        document.querySelectorAll('[data-confirm]').forEach(element => {
            const message = element.getAttribute('data-confirm') || 'Are you sure?';

            if (element.tagName === 'FORM') {
                element.addEventListener('submit', event => {
                    if (!window.confirm(message)) {
                        event.preventDefault();
                    }
                });
            } else {
                element.addEventListener('click', event => {
                    if (!window.confirm(message)) {
                        event.preventDefault();
                    }
                });
            }
        });
    }

    function resolvePath(source, path) {
        if (!source || !path) {
            return undefined;
        }
        return path.split('.').reduce((carry, key) => {
            if (carry && Object.prototype.hasOwnProperty.call(carry, key)) {
                return carry[key];
            }
            return undefined;
        }, source);
    }

    function formatValue(value, format) {
        if (value === null || value === undefined || value === '') {
            return '';
        }

        if (!format || !NUMBER_FORMATTERS[format]) {
            return String(value);
        }

        const numeric = Number(value);
        if (!Number.isFinite(numeric)) {
            return String(value);
        }

        return NUMBER_FORMATTERS[format].format(numeric);
    }

    function updateBindings(root, attribute, data) {
        if (!root) {
            return;
        }

        root.querySelectorAll(`[${attribute}]`).forEach(element => {
            const path = element.getAttribute(attribute);
            if (!path) {
                return;
            }
            const rawValue = resolvePath(data, path);
            const format = element.getAttribute('data-format');
            element.textContent = formatValue(rawValue, format);
        });
    }

    function escapeHtml(input) {
        return String(input)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function normalizeDateString(value) {
        if (!value) {
            return null;
        }
        return value.replace(' ', 'T');
    }

    function formatDate(value, variant = 'short') {
        const normalized = normalizeDateString(value);
        if (!normalized) {
            return '';
        }

        const date = new Date(normalized);
        if (Number.isNaN(date.getTime())) {
            return value;
        }

        const formatter = DATE_FORMATTERS[variant] || DATE_FORMATTERS.short;
        return formatter.format(date);
    }

    function setHidden(element, hidden) {
        if (!element) {
            return;
        }
        element.hidden = Boolean(hidden);
    }

    function capitalize(text) {
        if (!text) {
            return '';
        }
        return text.charAt(0).toUpperCase() + text.slice(1);
    }

    function renderSalesChart(canvas, chartData) {
        if (!canvas || !window.Chart) {
            return;
        }

        const context = canvas.getContext('2d');
        if (!context) {
            return;
        }

        const labels = Array.isArray(chartData?.labels) ? chartData.labels : [];
        const totals = Array.isArray(chartData?.totals) ? chartData.totals : [];
        const numericTotals = totals.map(value => {
            const numeric = Number(value);
            return Number.isFinite(numeric) ? numeric : 0;
        });
        const hasData = labels.length > 0 && numericTotals.some(value => value > 0);
        const wrapper = canvas.closest('[data-chart-wrapper]');
        if (wrapper) {
            wrapper.classList.toggle('chart-wrapper--empty', !hasData);
            const emptyState = wrapper.querySelector('.chart-empty-state');
            if (emptyState) {
                emptyState.hidden = hasData;
            }
        }

        if (!hasData) {
            if (canvas.__kidstoreChart) {
                canvas.__kidstoreChart.destroy();
                canvas.__kidstoreChart = null;
            }
            context.clearRect(0, 0, canvas.width, canvas.height);
            return;
        }

        if (canvas.__kidstoreChart) {
            canvas.__kidstoreChart.data.labels = labels;
            canvas.__kidstoreChart.data.datasets[0].data = numericTotals;
            canvas.__kidstoreChart.update();
            return;
        }

        canvas.__kidstoreChart = new window.Chart(context, {
            type: 'line',
            data: {
                labels,
                datasets: [{
                    label: 'Sales',
                    data: numericTotals,
                    tension: 0.35,
                    borderColor: '#6366f1',
                    backgroundColor: 'rgba(99, 102, 241, 0.15)',
                    fill: true,
                    pointRadius: 4,
                    pointBackgroundColor: '#4f46e5',
                }],
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: context => {
                                const numeric = Number(context.parsed.y);
                                if (!Number.isFinite(numeric)) {
                                    return context.parsed.y;
                                }
                                return `$${NUMBER_FORMATTERS.currency.format(numeric)}`;
                            },
                        },
                    },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: value => `$${NUMBER_FORMATTERS.integer.format(Number(value))}`,
                        },
                    },
                },
            },
        });
    }

    function renderStatusGrid(container, breakdown) {
        if (!container) {
            return;
        }

        const html = STATUS_ORDER.map(status => {
            const total = Number(breakdown?.[status] ?? 0);
            return `<div class="status-card">
                <span class="status-dot status-${escapeHtml(status)}"></span>
                <div>
                    <strong>${escapeHtml(capitalize(status))}</strong>
                    <span>${NUMBER_FORMATTERS.integer.format(total)} orders</span>
                </div>
            </div>`;
        }).join('');

        container.innerHTML = html;
    }

    function renderRecentOrders(mainEl, prefix, orders) {
        const table = mainEl.querySelector('[data-dashboard-recent-orders-table]');
        const tbody = mainEl.querySelector('[data-dashboard-recent-orders]');
        const empty = mainEl.querySelector('[data-dashboard-recent-orders-empty]');

        if (!table || !tbody || !empty) {
            return;
        }

        if (!Array.isArray(orders) || orders.length === 0) {
            tbody.innerHTML = '';
            setHidden(table, true);
            setHidden(empty, false);
            return;
        }

        const rows = orders.map(order => {
            const orderId = Number(order.order_id ?? 0);
            const status = String(order.status ?? '');
            const link = `${prefix}pages/order_view.php?id=${encodeURIComponent(orderId)}`;
            return `<tr>
                <td><a href="${link}">#${String(orderId).padStart(5, '0')}</a></td>
                <td>${escapeHtml(order.customer_name ?? '')}</td>
                <td><span class="tag status-${escapeHtml(status)}">${escapeHtml(capitalize(status))}</span></td>
                <td>$${NUMBER_FORMATTERS.currency.format(Number(order.total_price ?? 0))}</td>
                <td>${escapeHtml(formatDate(order.created_at ?? '', 'short'))}</td>
            </tr>`;
        }).join('');

        tbody.innerHTML = rows;
        setHidden(table, false);
        setHidden(empty, true);
    }

    function renderRecentProducts(mainEl, products) {
        const table = mainEl.querySelector('[data-dashboard-recent-products-table]');
        const tbody = mainEl.querySelector('[data-dashboard-recent-products]');
        const empty = mainEl.querySelector('[data-dashboard-recent-products-empty]');

        if (!table || !tbody || !empty) {
            return;
        }

        if (!Array.isArray(products) || products.length === 0) {
            tbody.innerHTML = '';
            setHidden(table, true);
            setHidden(empty, false);
            return;
        }

        const rows = products.map(product => {
            const status = String(product.status ?? '');
            return `<tr>
                <td>${escapeHtml(product.product_name ?? '')}</td>
                <td>$${NUMBER_FORMATTERS.currency.format(Number(product.price ?? 0))}</td>
                <td>${NUMBER_FORMATTERS.integer.format(Number(product.stock_quantity ?? 0))}</td>
                <td><span class="tag status-${escapeHtml(status)}">${escapeHtml(capitalize(status))}</span></td>
            </tr>`;
        }).join('');

        tbody.innerHTML = rows;
        setHidden(table, false);
        setHidden(empty, true);
    }

    function initDashboard(mainEl, prefix) {
        const salesCanvas = document.getElementById('salesChart');
        if (salesCanvas) {
            const payload = salesCanvas.getAttribute('data-sales-chart');
            if (payload) {
                try {
                    const initialData = JSON.parse(payload);
                    renderSalesChart(salesCanvas, initialData);
                } catch (error) {
                    console.error('Failed to render sales chart', error);
                }
            }
        }

        const endpoint = `${prefix}api/dashboard_snapshot.php`;
        const REFRESH_INTERVAL = 15000;

        let intervalId = 0;

        const refresh = async () => {
            try {
                const response = await fetch(endpoint, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                if (!response.ok) {
                    throw new Error(`Request failed with status ${response.status}`);
                }
                const payload = await response.json();
                if (!payload?.success) {
                    throw new Error(payload?.message || 'Unknown error');
                }

                updateBindings(mainEl, 'data-dashboard-bind', {
                    metrics: payload.metrics ?? {},
                    productOverview: payload.productOverview ?? {},
                    customerGlance: payload.customerGlance ?? {},
                });
                renderStatusGrid(mainEl.querySelector('[data-dashboard-order-pipeline]'), payload.orderBreakdown ?? {});
                renderRecentOrders(mainEl, prefix, payload.recentOrders ?? []);
                renderRecentProducts(mainEl, payload.recentProducts ?? []);
                if (salesCanvas) {
                    renderSalesChart(salesCanvas, payload.salesChart ?? {});
                }
            } catch (error) {
                console.warn('Dashboard refresh failed:', error);
            }
        };

        refresh();
        intervalId = window.setInterval(refresh, REFRESH_INTERVAL);

        return () => window.clearInterval(intervalId);
    }

    function renderOrdersBreakdown(container, breakdown) {
        if (!container) {
            return;
        }

        const html = STATUS_ORDER.map(status => {
            const total = Number(breakdown?.[status] ?? 0);
            return `<div class="status-card">
                <span class="status-dot status-${escapeHtml(status)}"></span>
                <div>
                    <strong>${escapeHtml(capitalize(status))}</strong>
                    <span>${NUMBER_FORMATTERS.integer.format(total)} orders</span>
                </div>
            </div>`;
        }).join('');

        container.innerHTML = html;
    }

    function renderOrdersTable(mainEl, prefix, orders) {
        const table = mainEl.querySelector('[data-orders-table]');
        const tbody = mainEl.querySelector('[data-orders-table-body]');
        const empty = mainEl.querySelector('[data-orders-empty]');

        if (!table || !tbody || !empty) {
            return;
        }

        if (!Array.isArray(orders) || orders.length === 0) {
            tbody.innerHTML = '';
            setHidden(table, true);
            setHidden(empty, false);
            return;
        }

        const rows = orders.map(order => {
            const orderId = Number(order.order_id ?? 0);
            const status = String(order.status ?? '');
            const link = `${prefix}pages/order_view.php?id=${encodeURIComponent(orderId)}`;
            return `<tr>
                <td>#${String(orderId).padStart(5, '0')}</td>
                <td>${escapeHtml(order.customer_name ?? '')}</td>
                <td>$${NUMBER_FORMATTERS.currency.format(Number(order.total_price ?? 0))}</td>
                <td><span class="tag status-${escapeHtml(status)}">${escapeHtml(capitalize(status))}</span></td>
                <td>${escapeHtml(formatDate(order.created_at ?? '', 'short'))}</td>
                <td><a href="${link}" class="button secondary button-compact">View</a></td>
            </tr>`;
        }).join('');

        tbody.innerHTML = rows;
        setHidden(table, false);
        setHidden(empty, true);
    }

    function initOrdersList(mainEl, prefix) {
        const params = new URLSearchParams();
        const current = new URLSearchParams(window.location.search);
        const status = current.get('status');
        const search = current.get('q');
        if (status) {
            params.set('status', status);
        }
        if (search) {
            params.set('q', search);
        }
        const queryString = params.toString();
        const endpoint = `${prefix}api/orders_snapshot.php${queryString ? `?${queryString}` : ''}`;
        const REFRESH_INTERVAL = 15000;

        let intervalId = 0;

        const refresh = async () => {
            try {
                const response = await fetch(endpoint, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                if (!response.ok) {
                    throw new Error(`Request failed with status ${response.status}`);
                }
                const payload = await response.json();
                if (!payload?.success) {
                    throw new Error(payload?.message || 'Unknown error');
                }

                renderOrdersBreakdown(mainEl.querySelector('[data-orders-breakdown]'), payload.orderBreakdown ?? {});
                renderOrdersTable(mainEl, prefix, payload.orders ?? []);
                const totalElement = mainEl.querySelector('[data-orders-total]');
                if (totalElement) {
                    totalElement.textContent = NUMBER_FORMATTERS.integer.format(Number(payload.totalOrders ?? 0));
                }
            } catch (error) {
                console.warn('Orders refresh failed:', error);
            }
        };

        refresh();
        intervalId = window.setInterval(refresh, REFRESH_INTERVAL);

        return () => window.clearInterval(intervalId);
    }

    function renderOrderItems(tbody, items) {
        if (!tbody) {
            return;
        }

        if (!Array.isArray(items) || items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4">No items found for this order.</td></tr>';
            return;
        }

        const rows = items.map(item => `<tr>
            <td>${escapeHtml(item.product_name ?? '')}</td>
            <td>$${NUMBER_FORMATTERS.currency.format(Number(item.price ?? 0))}</td>
            <td>${NUMBER_FORMATTERS.integer.format(Number(item.quantity ?? 0))}</td>
            <td>$${NUMBER_FORMATTERS.currency.format(Number(item.line_total ?? 0))}</td>
        </tr>`).join('');

        tbody.innerHTML = rows;
    }

    function updateOrderView(mainEl, prefix, payload) {
        const order = payload?.order;
        if (!order) {
            return;
        }

        const statusBadge = mainEl.querySelector('[data-order-status]');
        if (statusBadge) {
            const status = String(order.status ?? '');
            statusBadge.textContent = `Status: ${order.status_label ?? capitalize(status)}`;
            statusBadge.className = `order-status status-${status}`;
        }

        const createdAt = mainEl.querySelector('[data-order-created-at]');
        if (createdAt) {
            createdAt.textContent = formatDate(order.created_at, 'long');
            if (order.created_at) {
                createdAt.setAttribute('datetime', String(order.created_at));
            }
        }

        const customer = order.customer ?? {};
        const customerName = mainEl.querySelector('[data-order-customer-name]');
        if (customerName) {
            customerName.textContent = customer.name ?? '';
        }
        const customerEmail = mainEl.querySelector('[data-order-customer-email]');
        if (customerEmail) {
            customerEmail.textContent = customer.email ?? '';
        }
        const customerPhone = mainEl.querySelector('[data-order-customer-phone]');
        if (customerPhone) {
            const phone = customer.phone ?? '';
            customerPhone.textContent = phone !== '' ? phone : 'N/A';
        }

        const payment = order.payment ?? null;
        const paymentDetails = mainEl.querySelector('[data-order-payment-details]');
        const paymentEmpty = mainEl.querySelector('[data-order-payment-empty]');
        if (payment) {
            setHidden(paymentDetails, false);
            setHidden(paymentEmpty, true);
            const method = mainEl.querySelector('[data-order-payment-method]');
            if (method) {
                method.textContent = payment.payment_method ?? '';
            }
            const status = mainEl.querySelector('[data-order-payment-status]');
            if (status) {
                status.textContent = capitalize(payment.payment_status ?? '');
            }
            const amount = mainEl.querySelector('[data-order-payment-amount]');
            if (amount) {
                amount.textContent = NUMBER_FORMATTERS.currency.format(Number(payment.amount ?? 0));
            }
        } else {
            setHidden(paymentDetails, true);
            setHidden(paymentEmpty, false);
        }

        const shipping = order.shipping ?? null;
        const shippingDetails = mainEl.querySelector('[data-order-shipping-details]');
        const shippingEmpty = mainEl.querySelector('[data-order-shipping-empty]');
        if (shipping) {
            setHidden(shippingDetails, false);
            setHidden(shippingEmpty, true);
            const name = mainEl.querySelector('[data-order-shipping-recipient]');
            if (name) {
                name.textContent = shipping.recipient_name ?? '';
            }
            const address = mainEl.querySelector('[data-order-shipping-address]');
            if (address) {
                address.textContent = shipping.address_line ?? '';
            }
            const city = mainEl.querySelector('[data-order-shipping-city]');
            if (city) {
                city.textContent = shipping.city ?? '';
            }
            const postal = mainEl.querySelector('[data-order-shipping-postal]');
            if (postal) {
                postal.textContent = shipping.postal_code ?? '';
            }
            const country = mainEl.querySelector('[data-order-shipping-country]');
            if (country) {
                country.textContent = shipping.country ?? '';
            }
            const phone = mainEl.querySelector('[data-order-shipping-phone]');
            if (phone) {
                const value = shipping.phone ?? '';
                phone.textContent = value !== '' ? value : 'N/A';
            }
        } else {
            setHidden(shippingDetails, true);
            setHidden(shippingEmpty, false);
        }

        const itemsContainer = mainEl.querySelector('[data-order-items-body]');
        renderOrderItems(itemsContainer, order.items ?? []);

        const statusSelect = mainEl.querySelector('#status');
        if (statusSelect && typeof statusSelect.value !== 'undefined' && order.status) {
            statusSelect.value = order.status;
        }
    }

    function initOrderView(mainEl, prefix) {
        const dataNode = document.getElementById('order-page-data');
        const orderId = dataNode?.dataset.orderId;
        if (!orderId) {
            return null;
        }

        const endpoint = `${prefix}api/order_summary.php?id=${encodeURIComponent(orderId)}`;
        const REFRESH_INTERVAL = 12000;
        let active = true;
        let timeoutId = 0;
        let controller = null;

        const scheduleNext = () => {
            if (!active) {
                return;
            }
            timeoutId = window.setTimeout(refresh, REFRESH_INTERVAL);
        };

        const refresh = async () => {
            if (!active) {
                return;
            }
            if (controller) {
                controller.abort();
            }
            controller = new AbortController();
            try {
                const response = await fetch(endpoint, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                    signal: controller.signal,
                });
                if (!response.ok) {
                    throw new Error(`Request failed with status ${response.status}`);
                }
                const payload = await response.json();
                if (!payload?.success) {
                    throw new Error(payload?.message || 'Unknown error');
                }
                updateOrderView(mainEl, prefix, payload);
            } catch (error) {
                if (error.name !== 'AbortError') {
                    console.warn('Order refresh failed:', error);
                }
            } finally {
                scheduleNext();
            }
        };

        refresh();

        const cleanup = () => {
            active = false;
            if (timeoutId) {
                window.clearTimeout(timeoutId);
            }
            if (controller) {
                controller.abort();
            }
        };

        window.kidstoreAdmin = window.kidstoreAdmin || {};
        window.kidstoreAdmin.refreshOrderDetails = () => {
            if (!active) {
                return;
            }
            if (timeoutId) {
                window.clearTimeout(timeoutId);
            }
            refresh();
        };

        return cleanup;
    }

    document.addEventListener('DOMContentLoaded', () => {
        setupConfirmHandlers();

        const mainEl = document.querySelector('.admin-main');
        if (!mainEl) {
            return;
        }

        const prefix = mainEl.getAttribute('data-admin-prefix') || '';
        const page = mainEl.getAttribute('data-admin-page') || '';

        let cleanup = null;
        if (page === 'dashboard') {
            cleanup = initDashboard(mainEl, prefix);
        } else if (page === 'orders-list') {
            cleanup = initOrdersList(mainEl, prefix);
        } else if (page === 'order-view') {
            cleanup = initOrderView(mainEl, prefix);
        } else {
            const salesCanvas = document.getElementById('salesChart');
            if (salesCanvas) {
                const payload = salesCanvas.getAttribute('data-sales-chart');
                if (payload) {
                    try {
                        renderSalesChart(salesCanvas, JSON.parse(payload));
                    } catch (error) {
                        console.error('Failed to render sales chart', error);
                    }
                }
            }
        }

        if (cleanup) {
            window.addEventListener('beforeunload', cleanup);
        }
    });
})();
