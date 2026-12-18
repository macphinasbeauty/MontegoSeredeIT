<?php $page = "montego-foods"; ?>
@extends('layout.mainlayout')

@section('content')
@php
    $mealPayload = $meals->map(function ($meal) {
        return [
            'id'                 => $meal->id,
            'name'               => $meal->name,
            'category'           => $meal->category,
            'price'              => (float) $meal->price,
            'delivery_fee'       => $meal->delivery_fee,
            'delivery_minutes'   => (int) ($meal->delivery_minutes ?? 30),
            'restaurant'         => $meal->restaurant,
            'description'        => $meal->description,
            'image_url'          => $meal->image_url,
            'cuisine_tag'        => $meal->cuisine_tag,
            'most_loved'         => (bool) $meal->most_loved,
            'today_offer'        => (bool) $meal->today_offer,
            'is_new'             => (bool) $meal->is_new,
            'customization_groups' => $meal->customization_groups ?? [],
        ];
    })->values();

    $categoryCounts = $meals->groupBy('category')->map->count();
@endphp

<style>
:root {
    --mf-green:    #1F7A3D;
    --mf-green-lt: #2FA157;
    --mf-cream:    #FFF8EE;
    --mf-dark:     #1A1410;
    --mf-muted:    #7A7468;
    --mf-border:   rgba(31,122,61,.15);
    --mf-shadow:   0 12px 30px rgba(26,20,16,.10);
}

/* ---------- Hero ---------- */
.mf-hero {
    background:
        radial-gradient(900px 400px at 85% -10%, rgba(47,161,87,.35), transparent 70%),
        linear-gradient(135deg, #1A1410 0%, #241a11 100%);
    padding: 118px 0 46px;
    border-bottom: 1px solid var(--mf-border);
}
.mf-hero h1 { color: #fff; font-weight: 800; letter-spacing: -.5px; margin-bottom: 10px; }
.mf-hero h1 span { color: var(--mf-green-lt); }
.mf-hero p { color: #cfc7ba; max-width: 560px; margin-bottom: 22px; }
.mf-hero-search {
    display: flex; align-items: center; gap: 10px;
    background: #fff; border-radius: 14px; padding: 8px 8px 8px 16px;
    max-width: 560px; box-shadow: var(--mf-shadow);
}
.mf-hero-search input {
    border: 0; outline: 0; flex: 1; font-size: .98rem; background: transparent; min-width: 0;
}
.mf-hero-search input:focus-visible { outline: 2px solid var(--mf-green); outline-offset: 2px; border-radius: 8px; }
.mf-hero-search button {
    background: var(--mf-green); color: #fff; border: 0; border-radius: 10px;
    padding: 10px 18px; font-weight: 600; white-space: nowrap;
}
.mf-hero-facts { display: flex; flex-wrap: wrap; gap: 22px; margin-top: 26px; }
.mf-hero-fact { color: #cfc7ba; font-size: .86rem; display: flex; align-items: center; gap: 7px; }
.mf-hero-fact strong { color: #fff; font-size: 1rem; }

/* ---------- Toolbar ---------- */
.mf-toolbar {
    position: sticky; top: 0; z-index: 30;
    background: rgba(255,248,238,.96); backdrop-filter: blur(8px);
    border-bottom: 1px solid var(--mf-border);
    padding: 12px 0;
}
.mf-chips { display: flex; gap: 8px; overflow-x: auto; scrollbar-width: none; padding-bottom: 2px; }
.mf-chips::-webkit-scrollbar { display: none; }
.mf-chip {
    display: inline-flex; align-items: center; gap: 7px;
    padding: 8px 16px; border-radius: 999px; background: #fff;
    border: 1px solid var(--mf-border); color: var(--mf-dark);
    font-weight: 600; font-size: .875rem; white-space: nowrap; cursor: pointer;
    transition: background .15s ease, color .15s ease, border-color .15s ease;
}
.mf-chip:hover { border-color: var(--mf-green); }
.mf-chip:focus-visible { outline: 2px solid var(--mf-green); outline-offset: 2px; }
.mf-chip.active { background: var(--mf-green); border-color: var(--mf-green); color: #fff; }
.mf-chip .mf-chip-count {
    background: rgba(31,122,61,.10); color: var(--mf-green);
    border-radius: 999px; padding: 1px 7px; font-size: .75rem; font-weight: 700;
}
.mf-chip.active .mf-chip-count { background: rgba(255,255,255,.22); color: #fff; }

/* ---------- Grid ---------- */
.mf-section { padding: 30px 0 110px; }
.mf-results-line { color: var(--mf-muted); font-size: .875rem; margin-bottom: 16px; }

.mf-card {
    background: #fff; border: 1px solid var(--mf-border); border-radius: 16px;
    overflow: hidden; height: 100%; display: flex; flex-direction: column;
    transition: transform .18s ease, box-shadow .18s ease;
}
.mf-card:hover { transform: translateY(-4px); box-shadow: var(--mf-shadow); }
.mf-card-media {
    position: relative; height: 178px; background: linear-gradient(135deg, #EFE6D8, #DCE9DF);
    display: flex; align-items: center; justify-content: center; color: #9c9484;
}
.mf-card-media img { width: 100%; height: 100%; object-fit: cover; }
.mf-card-media .mf-media-icon { font-size: 2rem; }
.mf-badges { position: absolute; top: 10px; left: 10px; display: flex; flex-wrap: wrap; gap: 6px; }
.mf-badge {
    font-size: .72rem; font-weight: 700; padding: 4px 9px; border-radius: 999px;
    background: rgba(255,255,255,.94); color: var(--mf-dark); backdrop-filter: blur(4px);
}
.mf-badge.loved { background: #FDECEC; color: #C0392B; }
.mf-badge.offer { background: #FFF4DC; color: #A9761A; }
.mf-badge.new   { background: #E6F4FA; color: #1D7A9C; }
.mf-fee-flag {
    position: absolute; bottom: 10px; right: 10px;
    background: rgba(26,20,16,.82); color: #fff; font-size: .72rem; font-weight: 600;
    padding: 4px 10px; border-radius: 999px;
}

.mf-card-body { padding: 14px 16px 16px; display: flex; flex-direction: column; flex: 1; }
.mf-card-title { font-weight: 700; font-size: 1.02rem; color: var(--mf-dark); margin-bottom: 2px; }
.mf-card-rest { font-size: .82rem; color: var(--mf-muted); margin-bottom: 8px; }
.mf-card-desc {
    font-size: .85rem; color: var(--mf-muted); flex: 1; margin-bottom: 12px;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
.mf-meta { display: flex; align-items: center; gap: 12px; font-size: .78rem; color: var(--mf-muted); margin-bottom: 12px; }
.mf-meta span { display: inline-flex; align-items: center; gap: 4px; }
.mf-card-footer { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.mf-price { font-weight: 800; color: var(--mf-green); font-size: 1.05rem; line-height: 1.1; }
.mf-price small { display: block; font-weight: 500; color: var(--mf-muted); font-size: .72rem; }
.mf-add-btn {
    background: var(--mf-green); color: #fff; border: none; border-radius: 10px;
    padding: 9px 16px; font-weight: 600; font-size: .85rem; white-space: nowrap;
    display: inline-flex; align-items: center; gap: 6px;
}
.mf-add-btn:hover { background: var(--mf-green-lt); }
.mf-add-btn:focus-visible { outline: 2px solid var(--mf-dark); outline-offset: 2px; }

.mf-empty { text-align: center; padding: 70px 20px; color: var(--mf-muted); }
.mf-empty i { font-size: 2.4rem; display: block; margin-bottom: 12px; opacity: .5; }

/* ---------- Cart FAB ---------- */
.mf-fab {
    position: fixed; bottom: 22px; right: 22px; z-index: 1040;
    background: var(--mf-dark); color: #fff; border: none; border-radius: 999px;
    padding: 14px 22px; font-weight: 700; display: none; align-items: center; gap: 10px;
    box-shadow: 0 14px 30px rgba(0,0,0,.28);
}
.mf-fab.show { display: inline-flex; }
.mf-fab .mf-fab-count {
    background: var(--mf-green-lt); color: #fff; border-radius: 999px;
    padding: 1px 9px; font-size: .8rem;
}
.mf-fab .mf-fab-total { font-weight: 600; opacity: .85; font-size: .85rem; }

/* ---------- Drawer ---------- */
.mf-overlay {
    position: fixed; inset: 0; background: rgba(26,20,16,.5);
    z-index: 1050; opacity: 0; pointer-events: none; transition: opacity .2s ease;
}
.mf-overlay.show { opacity: 1; pointer-events: auto; }
.mf-drawer {
    position: fixed; top: 0; right: 0; height: 100%; width: 100%; max-width: 430px;
    background: #fff; z-index: 1060; transform: translateX(102%);
    transition: transform .24s ease; display: flex; flex-direction: column;
}
.mf-drawer.show { transform: translateX(0); }
.mf-drawer-head {
    padding: 18px 20px; border-bottom: 1px solid var(--mf-border);
    display: flex; align-items: center; justify-content: space-between;
}
.mf-drawer-items { flex: 1; overflow-y: auto; padding: 6px 20px; }
.mf-drawer-foot { padding: 16px 20px 20px; border-top: 1px solid var(--mf-border); background: #FFFDF9; }
.mf-cart-row { display: flex; gap: 12px; padding: 14px 0; border-bottom: 1px solid #F3EFE7; }
.mf-cart-row:last-child { border-bottom: 0; }
.mf-cart-row-main { flex: 1; min-width: 0; }
.mf-cart-row-name { font-weight: 600; font-size: .92rem; }
.mf-cart-row-opts { font-size: .76rem; color: var(--mf-muted); margin-top: 2px; }
.mf-qty { display: inline-flex; align-items: center; gap: 8px; margin-top: 8px; }
.mf-qty button {
    width: 28px; height: 28px; border-radius: 8px; border: 1px solid var(--mf-border);
    background: #fff; line-height: 1; font-weight: 700; color: var(--mf-dark);
}
.mf-qty button:disabled { opacity: .45; }
.mf-qty span { min-width: 18px; text-align: center; font-weight: 600; font-size: .88rem; }
.mf-totals { font-size: .9rem; }
.mf-totals .row-line { display: flex; justify-content: space-between; margin-bottom: 6px; color: var(--mf-muted); }
.mf-totals .row-line.grand { color: var(--mf-dark); font-weight: 800; font-size: 1.05rem; margin-top: 10px; }

/* ---------- Checkout ---------- */
.mf-checkout .modal-content { border-radius: 16px; border: 0; }
.mf-checkout .form-control, .mf-checkout .form-select { border-radius: 10px; }
.mf-status {
    border-radius: 12px; padding: 12px 14px; font-size: .87rem; display: none;
    align-items: flex-start; gap: 9px;
}
.mf-status.show { display: flex; }
.mf-status.info    { background: #EFF6FF; color: #1D4ED8; }
.mf-status.waiting { background: #FFF7E6; color: #A9761A; }
.mf-status.ok      { background: #E9F7EF; color: #1F7A3D; }
.mf-status.err     { background: #FDECEC; color: #C0392B; }

/* ---------- Customize modal ---------- */
.mf-custom .modal-content { border-radius: 16px; border: 0; }
.mf-group { border: 1px solid var(--mf-border); border-radius: 12px; padding: 12px 14px; margin-bottom: 12px; }
.mf-group-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
.mf-group-title { font-weight: 700; font-size: .92rem; }
.mf-group-note { font-size: .74rem; color: var(--mf-muted); }
.mf-option { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 6px 0; }
.mf-option label { display: flex; align-items: center; gap: 9px; font-size: .89rem; margin: 0; cursor: pointer; }
.mf-option .mf-delta { font-size: .8rem; color: var(--mf-green); font-weight: 700; }
.mf-group.invalid { border-color: #E74C3C; background: #FFF9F8; }

@media (max-width: 575.98px) {
    .mf-hero { padding-top: 100px; }
    .mf-hero h1 { font-size: 2rem; }
    .mf-card-media { height: 150px; }
    .mf-fab { right: 14px; bottom: 14px; padding: 12px 18px; }
}
</style>

<section class="mf-hero">
    <div class="container">
        <h1>Montego <span>Foods</span></h1>
        <p>Fresh meals from kitchens in Hola Town, delivered to your door. Pay with M-Pesa.</p>

        <form class="mf-hero-search" role="search" onsubmit="return false;">
            <i class="isax isax-search-normal-1"></i>
            <input type="search" id="mfSearch" placeholder="Search meals, restaurants or cuisine" aria-label="Search meals">
            <button type="button" id="mfSearchBtn">Find food</button>
        </form>

        <div class="mf-hero-facts">
            <div class="mf-hero-fact"><i class="isax isax-restaurant"></i><strong>{{ $meals->count() }}</strong> meals on the menu</div>
            <div class="mf-hero-fact"><i class="isax isax-category"></i><strong>{{ $categoryCounts->count() }}</strong> categories</div>
            <div class="mf-hero-fact"><i class="isax isax-truck-fast"></i>Delivery in <strong>30 min</strong></div>
        </div>
    </div>
</section>

<div class="mf-toolbar">
    <div class="container">
        <div class="mf-chips" id="mfChips">
            <button type="button" class="mf-chip active" data-category="all">
                All <span class="mf-chip-count">{{ $meals->count() }}</span>
            </button>
            @foreach($categoryCounts as $category => $count)
                <button type="button" class="mf-chip" data-category="{{ $category }}">
                    {{ $category }} <span class="mf-chip-count">{{ $count }}</span>
                </button>
            @endforeach
        </div>
    </div>
</div>

<section class="mf-section">
    <div class="container">
        <div class="mf-results-line" id="mfResultsLine">
            @if($meals->isEmpty())
                No meals are on the menu right now.
            @else
                Showing all {{ $meals->count() }} meals
            @endif
        </div>

        <div class="row g-4" id="mfGrid">
            @forelse($meals as $meal)
                <div class="col-xl-3 col-lg-4 col-md-6 mf-item"
                     data-category="{{ $meal->category }}"
                     data-search="{{ \Illuminate\Support\Str::lower(trim($meal->name.' '.$meal->restaurant.' '.$meal->cuisine_tag.' '.$meal->category.' '.$meal->description)) }}">
                    <article class="mf-card">
                        <div class="mf-card-media">
                            @if($meal->image_url)
                                <img src="{{ $meal->image_url }}" alt="{{ $meal->name }}" loading="lazy"
                                     onerror="this.style.display='none'">
                            @else
                                <i class="isax isax-restaurant mf-media-icon"></i>
                            @endif

                            <div class="mf-badges">
                                @if($meal->most_loved)<span class="mf-badge loved">Most loved</span>@endif
                                @if($meal->today_offer)<span class="mf-badge offer">Today&rsquo;s offer</span>@endif
                                @if($meal->is_new)<span class="mf-badge new">New</span>@endif
                            </div>

                            @if($meal->delivery_fee > 0)
                                <span class="mf-fee-flag">+ KES {{ number_format($meal->delivery_fee, 0) }} delivery</span>
                            @else
                                <span class="mf-fee-flag">Free delivery</span>
                            @endif
                        </div>

                        <div class="mf-card-body">
                            <h3 class="mf-card-title">{{ $meal->name }}</h3>
                            <div class="mf-card-rest">{{ $meal->restaurant ?: 'Montego Foods' }}</div>

                            @if($meal->description)
                                <p class="mf-card-desc">{{ $meal->description }}</p>
                            @endif

                            <div class="mf-meta">
                                <span><i class="isax isax-clock"></i>{{ (int) ($meal->delivery_minutes ?? 30) }} min</span>
                                @if($meal->cuisine_tag)
                                    <span><i class="isax isax-category"></i>{{ $meal->cuisine_tag }}</span>
                                @endif
                            </div>

                            <div class="mf-card-footer">
                                <div class="mf-price">
                                    KES {{ number_format($meal->price, 0) }}
                                    <small>per serving</small>
                                </div>
                                <button type="button" class="mf-add-btn" data-meal-id="{{ $meal->id }}">
                                    <i class="isax isax-add"></i>Add
                                </button>
                            </div>
                        </div>
                    </article>
                </div>
            @empty
                <div class="col-12">
                    <div class="mf-empty">
                        <i class="isax isax-restaurant"></i>
                        <h5 class="mb-2">The kitchen is quiet</h5>
                        <p class="mb-0">No meals are published yet. Please check back shortly.</p>
                    </div>
                </div>
            @endforelse
        </div>

        <div class="mf-empty d-none" id="mfNoResults">
            <i class="isax isax-search-status"></i>
            <h5 class="mb-2">Nothing matches that</h5>
            <p class="mb-0">Try a different search or pick another category.</p>
        </div>
    </div>
</section>

<button type="button" class="mf-fab" id="mfFab" aria-label="Open your cart">
    <i class="isax isax-shopping-cart"></i>
    <span>Your order</span>
    <span class="mf-fab-count" id="mfFabCount">0</span>
    <span class="mf-fab-total" id="mfFabTotal">KES 0</span>
</button>

<div class="mf-overlay" id="mfOverlay"></div>

<aside class="mf-drawer" id="mfDrawer" role="dialog" aria-modal="true" aria-labelledby="mfDrawerTitle">
    <div class="mf-drawer-head">
        <h5 class="mb-0" id="mfDrawerTitle">Your order</h5>
        <button type="button" class="btn-close" id="mfDrawerClose" aria-label="Close cart"></button>
    </div>
    <div class="mf-drawer-items" id="mfDrawerItems"></div>
    <div class="mf-drawer-foot">
        <div class="mf-totals mb-3">
            <div class="row-line"><span>Subtotal</span><span id="mfSubtotal">KES 0</span></div>
            <div class="row-line"><span>Delivery</span><span id="mfDelivery">KES 0</span></div>
            <div class="row-line grand"><span>Total</span><span id="mfTotal">KES 0</span></div>
        </div>
        <button type="button" class="btn w-100 py-2" style="background:var(--mf-green);color:#fff;font-weight:700;" id="mfCheckoutBtn">
            Checkout with M-Pesa
        </button>
        <p class="text-muted small text-center mt-2 mb-0">You will get an M-Pesa prompt on your phone.</p>
    </div>
</aside>

<div class="modal fade mf-checkout" id="mfCheckoutModal" tabindex="-1" aria-labelledby="mfCheckoutTitle">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title" id="mfCheckoutTitle">Checkout</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mf-status info show mb-3" id="mfCheckoutSummary"></div>

                <form id="mfCheckoutForm" novalidate>
                    <div class="mb-3">
                        <label class="form-label" for="mfName">Full name</label>
                        <input type="text" class="form-control" id="mfName" name="customer_name" autocomplete="name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="mfPhone">M-Pesa phone number</label>
                        <input type="tel" class="form-control" id="mfPhone" name="customer_phone"
                               inputmode="tel" placeholder="07XX XXX XXX" autocomplete="tel" required>
                        <small class="form-text text-muted">Safaricom number that will receive the payment prompt.</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="mfNotes">Delivery notes <span class="text-muted">(optional)</span></label>
                        <textarea class="form-control" id="mfNotes" name="notes" rows="2"
                                  placeholder="Landmark, gate colour, floor..."></textarea>
                    </div>
                </form>

                <div class="mf-status" id="mfPayStatus"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep browsing</button>
                <button type="button" class="btn px-4" style="background:var(--mf-green);color:#fff;font-weight:700;" id="mfPayBtn">
                    Pay <span id="mfPayAmount"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade mf-custom" id="mfCustomModal" tabindex="-1" aria-labelledby="mfCustomTitle">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header border-0">
                <div>
                    <h5 class="modal-title mb-1" id="mfCustomTitle">Customize</h5>
                    <div class="text-muted small" id="mfCustomSubtitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="mfCustomBody"></div>
            <div class="modal-footer border-0 d-flex justify-content-between align-items-center">
                <div class="mf-qty">
                    <button type="button" id="mfCustomMinus" aria-label="Fewer">-</button>
                    <span id="mfCustomQty">1</span>
                    <button type="button" id="mfCustomPlus" aria-label="More">+</button>
                </div>
                <button type="button" class="btn px-4" style="background:var(--mf-green);color:#fff;font-weight:700;" id="mfCustomAdd">
                    Add to order
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const MEALS = @json($mealPayload);
    const MEALS_BY_ID = {};
    MEALS.forEach(m => { MEALS_BY_ID[m.id] = m; });

    const ENDPOINTS = {
        pay: '{{ url('/api/montego/payments/mpesa/create') }}',
        status: '{{ url('/api/montego/payments/mpesa/status') }}',
    };

    const money = n => 'KES ' + Number(n || 0).toLocaleString('en-KE', { maximumFractionDigits: 0 });

    /* ---------------- cart ---------------- */
    // Each line is unique per meal + chosen options, so "Large + extra cheese"
    // and "Small" of the same meal stay separate rows.
    let cart = [];

    function lineKey(mealId, options) {
        // Options are objects ({label, priceDelta}), so key on the labels:
        // joining the raw objects would give every choice the same signature
        // and silently merge "Large" into "Regular".
        const sig = Object.keys(options || {}).sort().map(key => {
            const labels = [].concat(options[key])
                .map(o => (o && typeof o === 'object') ? (o.label || '') : String(o))
                .sort();
            return key + '=' + labels.join('|');
        }).join(';');

        return mealId + '::' + sig;
    }

    function optionsLabel(options) {
        const parts = [];
        Object.values(options || {}).forEach(v => {
            [].concat(v).forEach(x => { if (x && x.label) parts.push(x.label); });
        });
        return parts.join(', ');
    }

    function optionsDelta(options) {
        let sum = 0;
        Object.values(options || {}).forEach(v => {
            [].concat(v).forEach(x => { if (x && x.priceDelta) sum += Number(x.priceDelta); });
        });
        return sum;
    }

    function addLine(meal, options, qty) {
        const key = lineKey(meal.id, options);
        const existing = cart.find(l => l.key === key);

        if (existing) {
            existing.qty += qty;
        } else {
            cart.push({
                key,
                id: meal.id,
                name: meal.name,
                base: Number(meal.price),
                delta: optionsDelta(options),
                deliveryFee: Number(meal.delivery_fee || 0),
                options: options || {},
                label: optionsLabel(options),
                qty,
            });
        }

        renderCart();
    }

    function unitPrice(line) { return line.base + line.delta; }
    function subtotal() { return cart.reduce((s, l) => s + unitPrice(l) * l.qty, 0); }
    function deliveryFee() {
        // One delivery per order: charge the highest fee in the cart.
        return cart.reduce((max, l) => Math.max(max, l.deliveryFee), 0);
    }
    function grandTotal() { return subtotal() + deliveryFee(); }
    function itemCount() { return cart.reduce((s, l) => s + l.qty, 0); }

    function renderCart() {
        const itemsEl = document.getElementById('mfDrawerItems');
        const fab = document.getElementById('mfFab');

        document.getElementById('mfFabCount').textContent = itemCount();
        document.getElementById('mfFabTotal').textContent = money(grandTotal());
        fab.classList.toggle('show', cart.length > 0);

        document.getElementById('mfSubtotal').textContent = money(subtotal());
        document.getElementById('mfDelivery').textContent = deliveryFee() > 0 ? money(deliveryFee()) : 'Free';
        document.getElementById('mfTotal').textContent = money(grandTotal());
        document.getElementById('mfPayAmount').textContent = money(grandTotal());

        if (!cart.length) {
            itemsEl.innerHTML = `<div class="mf-empty py-5">
                <i class="isax isax-shopping-cart"></i>
                <p class="mb-0">Your order is empty. Add something from the menu.</p>
            </div>`;
            return;
        }

        itemsEl.innerHTML = cart.map(line => `
            <div class="mf-cart-row" data-key="${encodeURIComponent(line.key)}">
                <div class="mf-cart-row-main">
                    <div class="mf-cart-row-name">${escapeHtml(line.name)}</div>
                    ${line.label ? `<div class="mf-cart-row-opts">${escapeHtml(line.label)}</div>` : ''}
                    <div class="mf-qty">
                        <button type="button" data-act="dec" aria-label="Remove one ${escapeHtml(line.name)}">-</button>
                        <span>${line.qty}</span>
                        <button type="button" data-act="inc" aria-label="Add one ${escapeHtml(line.name)}">+</button>
                    </div>
                </div>
                <div class="text-end">
                    <div class="fw-semibold">${money(unitPrice(line) * line.qty)}</div>
                    <button type="button" class="btn btn-link btn-sm text-danger p-0 mt-1" data-act="remove">Remove</button>
                </div>
            </div>
        `).join('');
    }

    document.getElementById('mfDrawerItems').addEventListener('click', function (e) {
        const btn = e.target.closest('[data-act]');
        if (!btn) return;

        const row = btn.closest('.mf-cart-row');
        const key = decodeURIComponent(row.dataset.key);
        const line = cart.find(l => l.key === key);
        if (!line) return;

        if (btn.dataset.act === 'inc') line.qty += 1;
        if (btn.dataset.act === 'dec') line.qty -= 1;
        if (btn.dataset.act === 'remove' || line.qty <= 0) cart = cart.filter(l => l.key !== key);

        renderCart();
    });

    /* ---------------- search + categories ---------------- */
    let activeCategory = 'all';

    function applyFilters() {
        const term = (document.getElementById('mfSearch').value || '').trim().toLowerCase();
        let shown = 0;

        document.querySelectorAll('.mf-item').forEach(item => {
            const okCategory = activeCategory === 'all' || item.dataset.category === activeCategory;
            const okTerm = !term || (item.dataset.search || '').includes(term);
            const visible = okCategory && okTerm;
            item.style.display = visible ? '' : 'none';
            if (visible) shown += 1;
        });

        const total = document.querySelectorAll('.mf-item').length;
        const line = document.getElementById('mfResultsLine');
        const noResults = document.getElementById('mfNoResults');

        if (total === 0) {
            line.textContent = 'No meals are on the menu right now.';
            noResults.classList.add('d-none');
            return;
        }

        line.textContent = shown === total
            ? `Showing all ${total} meals`
            : `Showing ${shown} of ${total} meals`;

        noResults.classList.toggle('d-none', shown !== 0);
    }

    document.querySelectorAll('.mf-chip').forEach(chip => {
        chip.addEventListener('click', function () {
            document.querySelectorAll('.mf-chip').forEach(c => c.classList.remove('active'));
            this.classList.add('active');
            activeCategory = this.dataset.category;
            applyFilters();
        });
    });

    document.getElementById('mfSearch').addEventListener('input', applyFilters);
    document.getElementById('mfSearchBtn').addEventListener('click', applyFilters);

    /* ---------------- add to cart ---------------- */
    document.getElementById('mfGrid').addEventListener('click', function (e) {
        const btn = e.target.closest('.mf-add-btn');
        if (!btn) return;

        const meal = MEALS_BY_ID[btn.dataset.mealId];
        if (!meal) return;

        if (Array.isArray(meal.customization_groups) && meal.customization_groups.length) {
            openCustomizer(meal);
        } else {
            addLine(meal, {}, 1);
            flash(btn);
        }
    });

    function flash(btn) {
        const original = btn.innerHTML;
        btn.innerHTML = '<i class="isax isax-tick-circle"></i>Added';
        btn.disabled = true;
        setTimeout(() => { btn.innerHTML = original; btn.disabled = false; }, 900);
    }

    /* ---------------- customizer ---------------- */
    let customMeal = null;
    let customQty = 1;
    const customModalEl = document.getElementById('mfCustomModal');
    const customModal = window.bootstrap?.Modal ? new window.bootstrap.Modal(customModalEl) : null;

    function openCustomizer(meal) {
        customMeal = meal;
        customQty = 1;

        document.getElementById('mfCustomTitle').textContent = meal.name;
        document.getElementById('mfCustomSubtitle').textContent = money(meal.price) + ' base price';
        document.getElementById('mfCustomQty').textContent = '1';

        const body = document.getElementById('mfCustomBody');
        body.innerHTML = meal.customization_groups.map((group, gi) => {
            const options = Array.isArray(group.options) ? group.options : [];
            const type = group.multiSelect ? 'checkbox' : 'radio';
            const name = 'grp' + gi;

            return `<div class="mf-group" data-group="${gi}" data-required="${group.required ? '1' : '0'}">
                <div class="mf-group-head">
                    <div>
                        <div class="mf-group-title">${escapeHtml(group.title || 'Options')}</div>
                        <div class="mf-group-note">${group.required ? 'Required' : 'Optional'}${group.multiSelect ? ' · choose any' : ' · choose one'}</div>
                    </div>
                </div>
                ${options.map((opt, oi) => `
                    <div class="mf-option">
                        <label>
                            <input type="${type}" name="${name}" value="${oi}"
                                   data-label="${escapeHtml(opt.label || '')}"
                                   data-delta="${Number(opt.priceDelta || 0)}"
                                   ${opt.isDefault ? 'checked' : ''}>
                            <span>${escapeHtml(opt.label || 'Option')}</span>
                        </label>
                        ${Number(opt.priceDelta || 0) > 0
                            ? `<span class="mf-delta">+ ${money(opt.priceDelta)}</span>`
                            : ''}
                    </div>
                `).join('')}
            </div>`;
        }).join('');

        if (customModal) customModal.show();
    }

    document.getElementById('mfCustomMinus').addEventListener('click', () => {
        customQty = Math.max(1, customQty - 1);
        document.getElementById('mfCustomQty').textContent = customQty;
    });
    document.getElementById('mfCustomPlus').addEventListener('click', () => {
        customQty = Math.min(20, customQty + 1);
        document.getElementById('mfCustomQty').textContent = customQty;
    });

    document.getElementById('mfCustomAdd').addEventListener('click', function () {
        // Guard against a stale click while the dialog is still closing: without
        // this, a fast second click re-adds the previously chosen options.
        if (!customMeal || !customModalEl.classList.contains('show')) return;

        const groups = customMeal.customization_groups || [];
        const chosen = {};
        let missing = null;

        document.querySelectorAll('#mfCustomBody .mf-group').forEach(groupEl => {
            groupEl.classList.remove('invalid');
            const gi = Number(groupEl.dataset.group);
            const title = groups[gi]?.title || 'Options';
            const inputs = Array.from(groupEl.querySelectorAll('input:checked'));

            if (groupEl.dataset.required === '1' && inputs.length === 0 && !missing) {
                missing = title;
                groupEl.classList.add('invalid');
            }

            if (inputs.length) {
                chosen[title] = inputs.map(i => ({
                    label: i.dataset.label,
                    priceDelta: Number(i.dataset.delta || 0),
                }));
            }
        });

        if (missing) {
            document.querySelector('#mfCustomBody .mf-group.invalid')?.scrollIntoView({ block: 'center' });
            return;
        }

        addLine(customMeal, chosen, customQty);
        customMeal = null;
        if (customModal) customModal.hide();
        openDrawer();
    });

    /* ---------------- drawer ---------------- */
    const drawer = document.getElementById('mfDrawer');
    const overlay = document.getElementById('mfOverlay');

    function openDrawer() {
        drawer.classList.add('show');
        overlay.classList.add('show');
        document.getElementById('mfDrawerClose').focus();
    }
    function closeDrawer() {
        drawer.classList.remove('show');
        overlay.classList.remove('show');
    }

    document.getElementById('mfFab').addEventListener('click', openDrawer);
    document.getElementById('mfDrawerClose').addEventListener('click', closeDrawer);
    overlay.addEventListener('click', closeDrawer);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') closeDrawer();
    });

    /* ---------------- checkout ---------------- */
    const checkoutModalEl = document.getElementById('mfCheckoutModal');
    const checkoutModal = window.bootstrap?.Modal ? new window.bootstrap.Modal(checkoutModalEl) : null;
    const payStatus = document.getElementById('mfPayStatus');
    let pollTimer = null;

    function setStatus(kind, message) {
        payStatus.className = 'mf-status show ' + kind;
        payStatus.innerHTML = `<i class="isax ${
            kind === 'ok' ? 'isax-tick-circle' : kind === 'err' ? 'isax-close-circle' : 'isax-clock'
        }"></i><div>${escapeHtml(message)}</div>`;
    }

    function clearStatus() {
        payStatus.className = 'mf-status';
        payStatus.innerHTML = '';
    }

    document.getElementById('mfCheckoutBtn').addEventListener('click', function () {
        if (!cart.length) return;

        document.getElementById('mfCheckoutSummary').innerHTML =
            `<i class="isax isax-shopping-bag"></i><div>${itemCount()} item${itemCount() === 1 ? '' : 's'} · ${money(grandTotal())} including delivery</div>`;

        clearStatus();
        closeDrawer();
        if (checkoutModal) checkoutModal.show();
    });

    function normalisePhone(raw) {
        const digits = String(raw || '').replace(/[^0-9]/g, '');
        if (digits.startsWith('254')) return digits;
        if (digits.startsWith('0')) return '254' + digits.slice(1);
        if (digits.startsWith('7') || digits.startsWith('1')) return '254' + digits;
        return digits;
    }

    document.getElementById('mfPayBtn').addEventListener('click', async function () {
        const btn = this;
        const name = document.getElementById('mfName').value.trim();
        const phoneRaw = document.getElementById('mfPhone').value.trim();
        const phone = normalisePhone(phoneRaw);
        const notes = document.getElementById('mfNotes').value.trim();

        if (!name) { setStatus('err', 'Please enter the name for the delivery.'); document.getElementById('mfName').focus(); return; }
        if (phone.length !== 12 || !phone.startsWith('254')) {
            setStatus('err', 'Enter a valid Safaricom number, for example 0712 345 678.');
            document.getElementById('mfPhone').focus();
            return;
        }
        if (!cart.length) { setStatus('err', 'Your order is empty.'); return; }

        btn.disabled = true;
        const originalLabel = btn.innerHTML;
        btn.innerHTML = 'Sending prompt...';
        setStatus('info', 'Placing your order and sending the M-Pesa prompt...');

        try {
            // One call creates the order AND starts the STK push.
            const res = await fetch(ENDPOINTS.pay, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                    customer_name: name,
                    customer_phone: phone,
                    total: grandTotal(),
                    item_count: itemCount(),
                    notes: notes || null,
                    items: cart.map(l => ({
                        id: l.id,
                        name: l.name,
                        price: unitPrice(l),
                        quantity: l.qty,
                        options: l.label || null,
                    })),
                }),
            });

            const payload = await res.json().catch(() => ({}));

            if (!res.ok || !payload.success) {
                setStatus('err', payload.message || 'We could not start the payment. Please try again.');
                btn.disabled = false;
                btn.innerHTML = originalLabel;
                return;
            }

            const checkoutId = payload.data?.checkout_request_id || payload.data?.order_id;
            setStatus('waiting', payload.message || 'Check your phone and enter your M-Pesa PIN to confirm.');
            btn.innerHTML = 'Waiting for M-Pesa...';
            pollPayment(checkoutId, btn, originalLabel);
        } catch (error) {
            setStatus('err', 'Network problem: ' + error.message);
            btn.disabled = false;
            btn.innerHTML = originalLabel;
        }
    });

    function pollPayment(checkoutId, btn, originalLabel) {
        if (!checkoutId) {
            setStatus('err', 'Payment started but we have no reference to track it. Please check your M-Pesa messages.');
            btn.disabled = false;
            btn.innerHTML = originalLabel;
            return;
        }

        let attempts = 0;
        clearInterval(pollTimer);

        pollTimer = setInterval(async () => {
            attempts += 1;

            try {
                const res = await fetch(ENDPOINTS.status + '/' + encodeURIComponent(checkoutId), {
                    headers: { 'Accept': 'application/json' },
                });
                const payload = await res.json().catch(() => ({}));
                const status = payload.data?.status || 'pending';

                if (status === 'completed' || status === 'paid' || status === 'success') {
                    clearInterval(pollTimer);
                    setStatus('ok', 'Payment received. Your food is being prepared.');
                    cart = [];
                    renderCart();
                    btn.disabled = false;
                    btn.innerHTML = originalLabel;
                    setTimeout(() => checkoutModal?.hide(), 2600);
                    return;
                }

                if (status === 'failed' || status === 'cancelled') {
                    clearInterval(pollTimer);
                    setStatus('err', payload.data?.message || 'The payment was not completed. You can try again.');
                    btn.disabled = false;
                    btn.innerHTML = originalLabel;
                    return;
                }
            } catch (error) {
                // Keep waiting: a blip on the status call is not a failed payment.
            }

            if (attempts >= 24) {
                clearInterval(pollTimer);
                setStatus('err', 'Still waiting on M-Pesa. If you were charged, keep this page open and contact support.');
                btn.disabled = false;
                btn.innerHTML = originalLabel;
            }
        }, 2500);
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;').replaceAll("'", '&#39;');
    }

    applyFilters();
    renderCart();
});
</script>
@endpush
