(() => {
    const apiBase = `${window.location.origin}/api/v1`;
    const parts = window.location.pathname.split('/').filter(Boolean);
    const tableToken = parts[0] === 'order' && parts[1] ? parts[1] : new URLSearchParams(window.location.search).get('token');

    const state = {
        table: null,
        business: null,
        categories: [],
        products: [],
        selectedCategoryId: null,
        search: '',
        cart: [],
        modalProduct: null,
        modalVariantId: null,
        modalAddonIds: new Set(),
        modalQty: 1,
        activeOrderNumber: null,
        activePaymentUuid: null,
        pollTimer: null,
    };

    const $ = (id) => document.getElementById(id);
    const formatRp = (val) => `Rp${Math.round(Number(val || 0)).toLocaleString('id-ID')}`;
    const uuidV4 = () => crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = Math.random() * 16 | 0;
        return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
    });

    async function init() {
        if (!tableToken) {
            showError('Token QR meja tidak ditemukan di URL. Pindai QR Code pada meja Anda.');
            return;
        }

        try {
            const res = await fetch(`${apiBase}/public/tables/${encodeURIComponent(tableToken)}`);
            const json = await res.json();
            if (!res.ok || !json.success) {
                showError(json.message || 'QR meja tidak valid.');
                return;
            }

            state.table = json.data.table;
            state.business = json.data.business;
            state.categories = json.data.categories;
            state.products = json.data.products;

            $('cafe-name').textContent = state.business.cafe_name;
            $('cafe-tagline').textContent = state.business.tagline || 'Pesan langsung dari meja Anda';
            $('table-label').textContent = `${state.table.name} (${state.table.table_number})`;
            $('table-pill').classList.remove('hidden');

            $('loading-view').classList.add('hidden');
            $('menu-view').classList.remove('hidden');

            renderCategories();
            renderProducts();
        } catch (err) {
            showError('Gagal terhubung ke server kafe.');
        }
    }

    function showError(msg) {
        $('loading-view').classList.add('hidden');
        $('error-message').textContent = msg;
        $('error-view').classList.remove('hidden');
    }

    function renderCategories() {
        const container = $('category-tabs');
        const allBtn = `<button class="cat-chip ${state.selectedCategoryId === null ? 'active' : ''}" data-id="">Semua</button>`;
        const catBtns = state.categories.map((c) =>
            `<button class="cat-chip ${state.selectedCategoryId === c.id ? 'active' : ''}" data-id="${c.id}">${c.name}</button>`
        ).join('');
        container.innerHTML = allBtn + catBtns;

        container.querySelectorAll('.cat-chip').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.selectedCategoryId = btn.dataset.id ? Number(btn.dataset.id) : null;
                renderCategories();
                renderProducts();
            });
        });
    }

    function renderProducts() {
        const grid = $('product-grid');
        const q = state.search.trim().toLowerCase();
        const items = state.products.filter((p) => {
            if (state.selectedCategoryId !== null && p.category_id !== state.selectedCategoryId) return false;
            if (q && !p.name.toLowerCase().includes(q)) return false;
            return true;
        });

        grid.innerHTML = items.map((p) => `
            <article class="product-card">
                <div>
                    <div class="product-thumb">
                        ${p.image_url ? `<img src="${p.image_url}" alt="${p.name}">` : `<span>${p.name.slice(0, 2).toUpperCase()}</span>`}
                    </div>
                    <h4 class="product-name" style="margin-top:8px;">${p.name}</h4>
                    <div class="product-price" style="margin-top:4px;">${formatRp(p.selling_price)}</div>
                </div>
                <button class="btn-primary add-prod-btn" data-id="${p.id}" type="button">Tambah</button>
            </article>
        `).join('');

        grid.querySelectorAll('.add-prod-btn').forEach((btn) => {
            btn.addEventListener('click', () => openProductModal(Number(btn.dataset.id)));
        });
    }

    function openProductModal(productId) {
        const product = state.products.find((p) => p.id === productId);
        if (!product) return;

        state.modalProduct = product;
        state.modalQty = 1;
        state.modalAddonIds = new Set();
        const defaultVar = product.variants.find((v) => v.is_default) || product.variants[0] || null;
        state.modalVariantId = defaultVar ? defaultVar.id : null;

        $('modal-prod-name').textContent = product.name;
        $('modal-prod-desc').textContent = product.description || '';
        $('modal-item-notes').value = '';
        $('modal-qty-val').textContent = '1';

        const varWrap = $('modal-variants-wrap');
        if (product.variants.length > 0) {
            varWrap.classList.remove('hidden');
            $('modal-variants').innerHTML = product.variants.map((v) => `
                <button type="button" class="opt-chip ${state.modalVariantId === v.id ? 'selected' : ''}" data-vid="${v.id}">
                    ${v.name}${Number(v.price_adjustment) !== 0 ? ` (+${formatRp(v.price_adjustment)})` : ''}
                </button>
            `).join('');
            $('modal-variants').querySelectorAll('.opt-chip').forEach((chip) => {
                chip.addEventListener('click', () => {
                    state.modalVariantId = Number(chip.dataset.vid);
                    $('modal-variants').querySelectorAll('.opt-chip').forEach((c) => c.classList.remove('selected'));
                    chip.classList.add('selected');
                });
            });
        } else {
            varWrap.classList.add('hidden');
        }

        const addonsWrap = $('modal-addons-wrap');
        if (product.addons.length > 0) {
            addonsWrap.classList.remove('hidden');
            addonsWrap.innerHTML = product.addons.map((g) => `
                <div style="margin-bottom:10px;">
                    <label class="section-label">${g.name}</label>
                    <div class="chip-group">
                        ${g.options.map((o) => `
                            <button type="button" class="opt-chip addon-opt" data-oid="${o.id}">
                                ${o.name}${Number(o.price) > 0 ? ` (+${formatRp(o.price)})` : ''}
                            </button>
                        `).join('')}
                    </div>
                </div>
            `).join('');
            addonsWrap.querySelectorAll('.addon-opt').forEach((chip) => {
                chip.addEventListener('click', () => {
                    const oid = Number(chip.dataset.oid);
                    if (state.modalAddonIds.has(oid)) {
                        state.modalAddonIds.delete(oid);
                        chip.classList.remove('selected');
                    } else {
                        state.modalAddonIds.add(oid);
                        chip.classList.add('selected');
                    }
                });
            });
        } else {
            addonsWrap.classList.add('hidden');
        }

        $('product-modal').classList.remove('hidden');
    }

    function addModalToCart() {
        const p = state.modalProduct;
        const variant = p.variants.find((v) => v.id === state.modalVariantId) || null;
        const addons = [];
        p.addons.forEach((g) => g.options.forEach((o) => {
            if (state.modalAddonIds.has(o.id)) addons.push(o);
        }));
        const notes = $('modal-item-notes').value.trim();

        const unit = Number(p.selling_price) + (variant ? Number(variant.price_adjustment) : 0);
        const addonsSum = addons.reduce((s, a) => s + Number(a.price), 0);
        const key = `${p.id}_${variant?.id || 0}_${addons.map((a) => a.id).sort().join(',')}_${notes}`;

        const existing = state.cart.find((c) => c.key === key);
        if (existing) {
            existing.quantity += state.modalQty;
        } else {
            state.cart.push({
                key,
                product: p,
                variant,
                addons,
                unitPrice: unit + addonsSum,
                quantity: state.modalQty,
                notes,
            });
        }

        $('product-modal').classList.add('hidden');
        updateCartBar();
    }

    function updateCartBar() {
        const totalQty = state.cart.reduce((s, i) => s + i.quantity, 0);
        const subtotal = state.cart.reduce((s, i) => s + (i.unitPrice * i.quantity), 0);

        if (totalQty === 0) {
            $('cart-bar').classList.add('hidden');
            return;
        }

        $('cart-bar-count').textContent = `${totalQty} Item • Meja ${state.table.table_number}`;
        $('cart-bar-total').textContent = formatRp(subtotal);
        $('cart-bar').classList.remove('hidden');
    }

    function renderCartModal() {
        const list = $('cart-items-list');
        if (state.cart.length === 0) {
            list.innerHTML = '<p class="muted">Keranjang masih kosong.</p>';
        } else {
            list.innerHTML = state.cart.map((item, idx) => `
                <div class="cart-item-row">
                    <div>
                        <strong>${item.product.name}${item.variant ? ` (${item.variant.name})` : ''}</strong>
                        ${item.addons.length ? `<div class="muted small">+ ${item.addons.map((a) => a.name).join(', ')}</div>` : ''}
                        ${item.notes ? `<div class="small" style="color:#d97706;">Catatan: ${item.notes}</div>` : ''}
                        <div class="small">${formatRp(item.unitPrice)} x ${item.quantity} = <strong>${formatRp(item.unitPrice * item.quantity)}</strong></div>
                    </div>
                    <div class="qty-stepper">
                        <button type="button" class="cart-dec" data-idx="${idx}">-</button>
                        <span>${item.quantity}</span>
                        <button type="button" class="cart-inc" data-idx="${idx}">+</button>
                    </div>
                </div>
            `).join('');

            list.querySelectorAll('.cart-dec').forEach((b) => b.addEventListener('click', () => {
                const idx = Number(b.dataset.idx);
                if (state.cart[idx].quantity > 1) state.cart[idx].quantity--;
                else state.cart.splice(idx, 1);
                updateCartBar();
                renderCartModal();
            }));
            list.querySelectorAll('.cart-inc').forEach((b) => b.addEventListener('click', () => {
                state.cart[Number(b.dataset.idx)].quantity++;
                updateCartBar();
                renderCartModal();
            }));
        }

        const subtotal = state.cart.reduce((s, i) => s + (i.unitPrice * i.quantity), 0);
        const taxRate = Number(state.business?.tax_rate || 10);
        const tax = Math.round(subtotal * taxRate / 100);
        const grand = subtotal + tax;

        $('cart-subtotal').textContent = formatRp(subtotal);
        $('cart-tax-label').textContent = `Pajak (${taxRate}%)`;
        $('cart-tax').textContent = formatRp(tax);
        $('cart-grand-total').textContent = formatRp(grand);
        $('confirm-checkout-btn').disabled = state.cart.length === 0;
    }

    async function confirmCheckout() {
        const btn = $('confirm-checkout-btn');
        btn.disabled = true;
        btn.textContent = 'Memproses Transaksi...';

        try {
            // CRITICAL BUSINESS RULE: Always creates a new independent transaction with fresh client_uuid.
            const res = await fetch(`${apiBase}/public/tables/${encodeURIComponent(tableToken)}/checkout`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                    client_uuid: uuidV4(),
                    customer_name: $('customer-name-input').value.trim() || null,
                    notes: $('order-notes-input').value.trim() || null,
                    payment_method: 'qris',
                    items: state.cart.map((c) => ({
                        product_id: c.product.id,
                        product_variant_id: c.variant ? c.variant.id : null,
                        addon_option_ids: c.addons.map((a) => a.id),
                        quantity: c.quantity,
                        notes: c.notes || null,
                    })),
                }),
            });

            const json = await res.json();
            if (!res.ok || !json.success) {
                alert(json.message || 'Gagal membuat pesanan.');
                btn.disabled = false;
                btn.textContent = 'Konfirmasi & Bayar QRIS';
                return;
            }

            state.cart = [];
            updateCartBar();
            $('cart-modal').classList.add('hidden');

            const tx = json.data.transaction;
            const order = json.data.order;
            const qris = json.data.qris;
            state.activeOrderNumber = order.order_number;
            state.activePaymentUuid = tx.payments?.[0]?.payment_uuid;

            showTracking(order.order_number, qris?.mode === 'sandbox_unconfigured');
        } catch (err) {
            alert('Terjadi gangguan koneksi saat checkout.');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Konfirmasi & Bayar QRIS';
        }
    }

    async function showTracking(orderNumber, isSandboxMode = false) {
        $('menu-view').classList.add('hidden');
        $('cart-bar').classList.add('hidden');
        $('tracking-view').classList.remove('hidden');

        if (isSandboxMode) {
            $('sandbox-pay-btn').classList.remove('hidden');
        }

        await refreshOrderStatus();
        clearInterval(state.pollTimer);
        state.pollTimer = setInterval(refreshOrderStatus, 4000);
    }

    async function refreshOrderStatus() {
        if (!state.activeOrderNumber) return;
        try {
            const res = await fetch(`${apiBase}/public/orders/${encodeURIComponent(state.activeOrderNumber)}`);
            const json = await res.json();
            if (!res.ok || !json.success) return;

            const d = json.data;
            $('track-order-number').textContent = d.order_number;
            $('track-trx-number').textContent = `${d.transaction.transaction_number} • Meja ${d.table?.table_number || '-'}`;

            const pStatus = d.transaction.payment_status;
            const badge = $('track-pay-badge');
            badge.className = `status-badge ${pStatus}`;
            badge.textContent = pStatus === 'paid' ? 'LUNAS (PAID)' : (pStatus === 'expired' ? 'KEDALUWARSA' : 'MENUNGGU BAYAR');

            if (pStatus === 'pending' && d.payment?.qris_url) {
                $('qris-box').classList.remove('hidden');
                $('qris-amount').textContent = formatRp(d.transaction.grand_total);
                $('qris-img').src = d.payment.qris_url;
            } else {
                $('qris-box').classList.add('hidden');
            }

            const stepsOrder = ['new', 'accepted', 'processing', 'ready', 'completed'];
            const currentIdx = stepsOrder.indexOf(d.status);
            document.querySelectorAll('.stepper .step').forEach((el) => {
                const idx = stepsOrder.indexOf(el.dataset.step);
                el.classList.toggle('active', idx <= currentIdx);
            });

            $('track-items').innerHTML = d.items.map((i) =>
                `<div class="row" style="display:flex;justify-content:space-between;padding:4px 0;">
                    <span>${i.quantity}x ${i.product_name}${i.variant_name ? ` (${i.variant_name})` : ''}</span>
                </div>`
            ).join('');

            if (d.status === 'completed' && pStatus === 'paid') {
                clearInterval(state.pollTimer);
            }
        } catch (_) {}
    }

    // Event bindings
    $('search-input').addEventListener('input', (e) => {
        state.search = e.target.value;
        renderProducts();
    });
    $('close-prod-modal').addEventListener('click', () => $('product-modal').classList.add('hidden'));
    $('modal-qty-dec').addEventListener('click', () => {
        if (state.modalQty > 1) {
            state.modalQty--;
            $('modal-qty-val').textContent = state.modalQty;
        }
    });
    $('modal-qty-inc').addEventListener('click', () => {
        state.modalQty++;
        $('modal-qty-val').textContent = state.modalQty;
    });
    $('modal-add-btn').addEventListener('click', addModalToCart);

    $('open-cart-btn').addEventListener('click', () => {
        renderCartModal();
        $('cart-modal').classList.remove('hidden');
    });
    $('close-cart-modal').addEventListener('click', () => $('cart-modal').classList.add('hidden'));
    $('confirm-checkout-btn').addEventListener('click', confirmCheckout);

    $('sandbox-pay-btn').addEventListener('click', async () => {
        if (!state.activePaymentUuid) return;
        await fetch(`${apiBase}/public/payments/${state.activePaymentUuid}/sandbox-simulate`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({ transaction_status: 'settlement' }),
        });
        await refreshOrderStatus();
    });

    $('new-order-btn').addEventListener('click', () => {
        clearInterval(state.pollTimer);
        state.activeOrderNumber = null;
        state.activePaymentUuid = null;
        $('tracking-view').classList.add('hidden');
        $('menu-view').classList.remove('hidden');
    });

    init();
})();
