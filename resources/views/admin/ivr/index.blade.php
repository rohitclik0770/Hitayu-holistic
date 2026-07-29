@extends('admin.layouts.app')

@section('page-title', 'IVR Calls')
@section('page-subtitle', '')

@section('page-actions')
    @php
        $ivrAvailabilityUser = auth()->user();
        $canToggleIvrAvailability = $ivrAvailabilityUser
            && ($ivrAvailabilityUser->roles()->where('name', 'ivr_staff')->exists()
                || $ivrAvailabilityUser->supportStaffProfile()->exists());
    @endphp
    <a href="{{ route('ecommerce.calling-queue', array_filter(['status' => 'follow_up', 'assigned_to' => ($filters['assigned_to'] ?? '') ?: null, 'date_from' => now()->toDateString(), 'date_to' => now()->toDateString()])) }}"
        class="btn btn-{{ ($filters['status'] ?? '') === 'follow_up' && ($filters['date_from'] ?? '') === now()->toDateString() && ($filters['date_to'] ?? '') === now()->toDateString() ? 'success' : 'outline-success' }} ivr-filter-btn ivr-filter-btn--wide"
        title="Today Followups">
        <i class="ti ti-calendar-time me-1"></i>Today Followups
    </a>
    <button type="button" class="btn btn-success ivr-filter-btn" data-bs-toggle="modal" data-bs-target="#manualIvrCallModal">
        <i class="ti ti-phone-plus me-1"></i>Manual Call
    </button>
    @if (user_can('orders.verify'))
        <form method="POST" action="{{ route('ivr.verify-payu-payments') }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-outline-success ivr-filter-btn" onclick="return confirm('Verify all PayU payment links now? Successful payments will be settled and eligible Shiprocket handoffs will be created.');">
                <i class="ti ti-credit-card-check me-1"></i>Verify PayU Payments
            </button>
        </form>
    @endif
    @if (user_can(['ivr.agents.manage', 'users.permissions']))
        <button type="button" class="btn btn-outline-success ivr-filter-btn" data-bs-toggle="modal" data-bs-target="#ivrAgentModal">
            <i class="ti ti-users-plus me-1"></i>Executives
        </button>
    @endif
    @if ($canToggleIvrAvailability)
        <form method="POST" action="{{ route('ivr.availability') }}" id="ivrAvailabilityForm" class="d-flex gap-2 align-items-center">
            @csrf
            @php
                $myIvrProfile = $ivrAvailabilityUser->ivrAgentProfile;
                $available = (bool) ($myIvrProfile?->is_available ?? false);
            @endphp
            <input type="hidden" name="is_available" value="{{ $available ? 0 : 1 }}">
            <input type="text" name="executive_number" class="form-control form-control-sm" placeholder="Your IVR number" value="{{ $myIvrProfile?->executive_number }}" style="width: 170px;">
            <button type="submit" class="btn btn-{{ $available ? 'success' : 'outline-primary' }}">
                <i class="ti ti-headset me-1"></i>{{ $available ? 'Available' : 'Go Available' }}
            </button>
        </form>
        <script>
            (function () {
                const form = document.getElementById('ivrAvailabilityForm');

                if (!form) {
                    return;
                }

                form.addEventListener('submit', function (event) {
                    event.preventDefault();

                    const availableInput = form.querySelector('input[name="is_available"]');
                    const numberInput = form.querySelector('input[name="executive_number"]');
                    const button = form.querySelector('button[type="submit"]');

                    $.ajax({
                        url: form.action,
                        method: 'POST',
                        dataType: 'json',
                        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                        data: {
                            is_available: availableInput.value,
                            executive_number: numberInput.value,
                        },
                        success: function (data) {
                            const available = !!data.is_available;

                            availableInput.value = available ? 0 : 1;
                            button.classList.toggle('btn-success', available);
                            button.classList.toggle('btn-outline-primary', !available);
                            button.innerHTML = '<i class="ti ti-headset me-1"></i>' + (available ? 'Available' : 'Go Available');
                        },
                    });
                });
            })();
        </script>
    @endif
@endsection

@section('content')
    @include('admin.partials.channel-dashboard-styles')

    <style>
        .ivr-stat-card {
            border: 1px solid #e7edf5;
            border-radius: 8px;
            background: #ffffff;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
        }

        .ivr-stat-card .card-body {
            min-height: 86px;
            padding: 14px;
        }

        .ivr-stat-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            border-radius: 8px;
            color: #ffffff;
            font-size: 20px;
            flex-shrink: 0;
        }

        .ivr-stat-card p {
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.25;
        }

        .ivr-stat-card h5 {
            color: #0f172a;
            font-size: 20px;
            line-height: 1.1;
        }

        .ivr-stat-card small {
            color: #94a3b8;
            font-size: 11px;
        }

        .ivr-product-panel {
            border: 1px solid #e9edf5;
            border-radius: 8px;
            background: #fbfcff;
            padding: 16px;
        }

        .ivr-availability-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 38px;
            padding: 8px 12px;
            border-radius: 6px;
            background: #fff;
            border: 1px solid #e9edf5;
            font-weight: 600;
        }

        .ivr-availability-pill.available {
            color: #0f8a4b;
            border-color: #bfe8d3;
            background: #f0fbf5;
        }

        .ivr-availability-pill.unavailable {
            color: #b42318;
            border-color: #ffd0ca;
            background: #fff5f3;
        }

        .manual-call-modal .modal-content {
            border: 0;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 24px 70px rgba(15, 23, 42, 0.22);
        }

        .manual-call-modal .modal-header {
            border: 0;
            color: #ffffff;
            background: linear-gradient(135deg, #16a34a 0%, #0f766e 100%);
            padding: 18px 20px;
        }

        .manual-call-modal .modal-title,
        .manual-call-modal .btn-close {
            color: #ffffff;
        }

        .manual-call-modal .btn-close {
            filter: invert(1) grayscale(100%) brightness(200%);
        }

        .manual-call-hero {
            border: 1px solid rgba(22, 163, 74, 0.12);
            border-radius: 12px;
            background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 70%);
            padding: 14px;
        }

        .manual-call-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #16a34a;
            background: #dcfce7;
            font-size: 22px;
            flex-shrink: 0;
        }

        .manual-call-section {
            border: 1px solid #e9edf5;
            border-radius: 12px;
            background: #ffffff;
            padding: 14px;
        }

        .manual-call-section-title {
            color: #0f172a;
            font-size: 13px;
            font-weight: 800;
            margin-bottom: 10px;
        }

        /* Modal tweaks for the IVR call details */
        .ivr-modal .modal-content {
            border-radius: 12px;
            box-shadow: 0 20px 50px rgba(2,6,23,0.16);
            overflow: hidden;
        }
        /* Theme header: use same green gradient as primary action buttons */
        .ivr-modal .modal-header {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            border-bottom: none;
            color: #ffffff;
            align-items: center;
            gap: 12px;
            padding: 18px 20px;
        }
        .ivr-modal .modal-header .modal-title { color: #ffffff; font-weight:700; }
        .ivr-modal .modal-header .btn-close {
            width: 38px; height: 38px; border-radius: 50%;
            background: rgba(255,255,255,0.12); border: none; padding: 6px;
            box-shadow: 0 2px 6px rgba(2,6,23,0.12);
            filter: none;
        }
        .ivr-modal .modal-body { background: #fbfcff; padding: 18px; }

        /* Tab styling inside call detail partial */
        .ivr-detail-modal .nav-tabs { border-bottom: none; padding-left: 6px; }
        .ivr-detail-modal .nav-tabs .nav-link {
            border: none; color: #334155; background: #ffffff; margin-right: 6px;
            padding: 8px 14px; border-radius: 8px; font-weight:600;
            transition: background-color 0.2s ease, color 0.2s ease;
        }
        .ivr-detail-modal .nav-tabs .nav-link:hover {
            background: rgba(34,197,94,0.10);
            color: #14532d;
        }
        .ivr-detail-modal .nav-tabs .nav-link.active {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            color: #ffffff; border: none;
            box-shadow: 0 8px 24px rgba(34,197,94,0.12);
        }
        .ivr-detail-modal .tab-content { background: transparent; }

        .ivr-form-section {
            border: 1px solid #e9edf5;
            border-radius: 8px;
            padding: 16px;
            background: #ffffff;
        }

        .ivr-form-section + .ivr-form-section {
            margin-top: 16px;
        }

        .ivr-section-title {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
        }

        .ivr-section-title h6 {
            margin: 0;
            font-weight: 700;
        }

        .ivr-product-row {
            border: 1px solid #eef1f6;
            border-radius: 8px;
            padding: 12px;
            background: #fbfcff;
        }

        .ivr-product-row .form-label {
            margin-bottom: .35rem;
            font-size: .88rem;
            font-weight: 600;
        }

        .ivr-product-row .ivr-product-controls {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            flex-wrap: wrap;
        }

        .ivr-product-row .ivr-product-controls .ivr-availability-pill {
            min-width: 130px;
            flex: 1 1 auto;
        }

        .ivr-product-row .ivr-remove-product {
            min-width: 0;
            padding: 0.55rem 0.8rem;
        }

        @media (max-width: 991.98px) {
            .ivr-product-row .ivr-product-controls {
                flex-direction: column;
                align-items: stretch;
            }
        }

        .ivr-action-panel {
            border: 1px solid #dbe7ff;
            border-radius: 8px;
            padding: 12px;
            background: #f7fbff;
        }

        .ivr-step-title {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .ivr-step-title span {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            color: #ffffff;
            background: #9dc83e;
            font-size: 12px;
            font-weight: 700;
        }

        .ivr-action-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
        }

        .ivr-action-card {
            position: relative;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            min-height: 82px;
            padding: 14px;
            border: 1px solid #dfe6f1;
            border-radius: 8px;
            background: #ffffff;
            cursor: pointer;
            transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
        }

        .ivr-action-card:hover,
        .ivr-action-card:has(input:checked) {
            border-color: #9dc83e;
            background: #fbfff1;
            box-shadow: 0 0 0 3px rgba(157, 200, 62, 0.12);
        }

        .ivr-action-card input {
            margin-top: 3px;
        }

        .ivr-action-card strong {
            display: block;
            color: #0f172a;
            line-height: 1.25;
        }

        .ivr-action-card small {
            display: block;
            margin-top: 4px;
            color: #64748b;
            line-height: 1.35;
        }

        @media (max-width: 575.98px) {
            .ivr-action-grid {
                grid-template-columns: 1fr;
            }
        }

        .ivr-form-section {
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }

        .ivr-section-title h6 {
            color: #0f172a;
        }

        .ivr-product-row {
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .ivr-product-row:focus-within {
            border-color: #9dc83e;
            box-shadow: 0 0 0 3px rgba(157, 200, 62, 0.12);
        }

        .ivr-product-row .select2-container {
            width: 100% !important;
        }

        .call-action-modal .select2-container {
            width: 100% !important;
        }

        .call-action-modal .select2-dropdown {
            z-index: 1060;
        }

        .ivr-order-products {
            border: 1px solid #e5ebf3;
            border-radius: 10px;
            background: #fbfcff;
        }

        .ivr-customer-detail-panel .card {
            border: 1px solid rgba(148, 163, 184, 0.18);
            border-radius: 14px;
            background: #ffffff;
        }

        .ivr-customer-detail-panel .card-header {
            background: #f8fbff;
            border-bottom: 1px solid rgba(148, 163, 184, 0.18);
        }

        .ivr-customer-detail-panel .card-body {
            background: transparent;
        }

        .ivr-customer-detail-panel .list-group-flush {
            margin: 0 -1rem;
            padding: 0 1rem 0.75rem;
        }

        .ivr-customer-detail-panel .list-group-item {
            border: 1px solid rgba(148, 163, 184, 0.16);
            border-radius: 10px;
            background: #f8fbff;
            margin-bottom: 0.75rem;
            padding: 0.9rem 1rem;
        }

        .ivr-customer-detail-panel .list-group-item:last-child {
            margin-bottom: 0;
        }

        .ivr-customer-detail-panel .badge.bg-light {
            background: #f1f5f9;
            border-color: rgba(148, 163, 184, 0.16);
            color: #334155;
        }

        .ivr-customer-detail-panel .text-muted.small {
            color: #334155;
            font-size: 0.95rem;
            font-weight: 600;
        }

        .ivr-customer-detail-panel .fw-semibold {
            color: #0f172a;
        }

        .ivr-customer-detail-panel .fw-semibold.fs-5 {
            font-size: 1.35rem;
            line-height: 1.2;
        }

        .ivr-customer-detail-panel .ivr-collapse-toggle {
            border-color: rgba(34, 197, 94, 0.25);
            color: #14532d;
            background: #f0fdf4;
        }

        .ivr-customer-detail-panel .ivr-collapse-toggle:hover {
            color: #14532d;
            background: #d1fae5;
            border-color: rgba(34, 197, 94, 0.35);
        }

        .ivr-customer-detail-panel .ivr-collapse-toggle .ti-chevron-down {
            color: #14532d;
        }

        .ivr-customer-detail-panel .badge.bg-primary {
            background: #d1fae5 !important;
            color: #14532d !important;
            border-color: rgba(34, 197, 94, 0.25) !important;
        }

        .ivr-customer-detail-panel .badge.bg-light {
            background: #f7fdf7 !important;
            color: #14532d !important;
            border-color: rgba(34, 197, 94, 0.18) !important;
        }

        .ivr-customer-detail-panel .badge.bg-secondary {
            background: #f0fdf4 !important;
            color: #166534 !important;
            border-color: rgba(34, 197, 94, 0.18) !important;
        }

        .ivr-customer-detail-panel .badge.bg-success {
            background: #dcfce7 !important;
            color: #14532d !important;
            border-color: rgba(74, 222, 128, 0.25) !important;
        }

        .ivr-products-table th {
            background: #f8fafc;
            color: #475569;
            border-bottom: 1px solid rgba(148, 163, 184, 0.2);
        }

        .ivr-products-table td {
            border-top: 1px solid rgba(148, 163, 184, 0.08);
        }

        .ivr-products-table tbody tr:hover {
            background: rgba(22, 163, 74, 0.06);
        }

        .ivr-products-table .text-end {
            color: #0f172a;
        }

        .btn-gradient-success {
            color: #ffffff;
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            border-color: transparent;
            box-shadow: 0 10px 20px rgba(16, 185, 129, 0.15);
        }

        .btn-gradient-success:hover,
        .btn-gradient-success:focus {
            background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);
            color: #ffffff;
            text-decoration: none;
        }

        .btn-outline-success {
            color: #14532d;
            border-color: rgba(34, 197, 94, 0.45);
            background: #f0fdf4;
        }

        .btn-outline-success:hover,
        .btn-outline-success:focus {
            color: #14532d;
            background: #dcfce7;
            border-color: rgba(34, 197, 94, 0.7);
        }

        .btn-light {
            background: #f7fdf7 !important;
            color: #14532d !important;
            border-color: rgba(34, 197, 94, 0.15) !important;
        }

        .btn-light:hover,
        .btn-light:focus {
            background: #ecfdf5 !important;
            color: #14532d !important;
        }

        .ivr-section-title h6,
        .ivr-order-products__title {
            color: #0f172a;
        }

        .ivr-order-products__hint,
        .text-muted.small {
            color: #334155;
            font-size: 0.95rem;
            font-weight: 600;
        }

        .ivr-customer-name {
            font-size: 1.15rem;
            line-height: 1.35;
            color: #0f172a;
        }

        .ivr-order-products .badge {
            background: #f8fafc;
            color: #334155;
            border: 1px solid rgba(148, 163, 184, 0.18);
        }

        .ivr-customer-detail-panel .card .card-body {
            padding: 18px;
        }

        .ivr-customer-detail-panel .card .card-header {
            padding: 16px 18px;
        }

        .ivr-customer-detail-panel .card .fw-semibold.fs-5,
        .ivr-customer-detail-panel .card .fw-semibold {
            color: #111827;
        }

        .ivr-customer-detail-panel .text-muted {
            color: #6b7280 !important;
        }

        .ivr-customer-detail-panel .badge.bg-secondary {
            background: #e2e8f0;
            color: #334155;
        }

        .ivr-customer-detail-panel .badge.bg-primary {
            background: #e0ebff;
            color: #1d4ed8;
        }

        .ivr-customer-detail-panel .badge.bg-success {
            background: #d1fae5;
            color: #166534;
        }

        .ivr-customer-detail-panel .badge.bg-light.text-dark.border {
            border-color: rgba(148, 163, 184, 0.16);
        }

        .ivr-order-products__summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 12px 14px;
        }

        .ivr-order-products__meta {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }

        .ivr-order-products__icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 8px;
            color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), .08);
            font-size: 18px;
            flex-shrink: 0;
        }

        .ivr-order-products__title {
            color: #0f172a;
            font-weight: 700;
            line-height: 1.25;
        }

        .ivr-order-products__hint {
            color: #64748b;
            font-size: 12px;
            line-height: 1.35;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 760px;
        }

        .ivr-products-toggle {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        .ivr-products-toggle .ti-chevron-down {
            transition: transform 0.2s ease;
        }

        .ivr-products-toggle[aria-expanded="true"] .ti-chevron-down {
            transform: rotate(180deg);
        }

        .ivr-collapse-toggle .ti-chevron-down {
            transition: transform 0.18s ease;
        }

        .ivr-rotated {
            transform: rotate(180deg) !important;
        }

        .ivr-products-table-wrap {
            border-top: 1px solid #e5ebf3;
            padding: 0 14px 14px;
        }

        .ivr-products-table {
            background: #ffffff;
        }

        .ivr-order-products-select {
            width: min(320px, 52vw);
            border-color: rgba(34, 197, 94, 0.22);
            color: #0f172a;
            font-size: 12px;
            font-weight: 700;
        }

        .ivr-products-table th {
            color: #475569;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .ivr-products-table td {
            vertical-align: middle;
        }

        @media (max-width: 767.98px) {
            .ivr-order-products__summary {
                align-items: flex-start;
                flex-direction: column;
            }

            .ivr-order-products__hint {
                max-width: 100%;
            }
        }

        .ivr-filter-card {
            border-color: #e5ebf3;
            border-radius: 8px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }

        .ivr-workspace-switcher {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 14px;
        }

        .ivr-workspace-tab {
            display: flex;
            align-items: center;
            gap: 12px;
            min-height: 82px;
            padding: 16px;
            border: 1px solid #e5ebf3;
            border-radius: 8px;
            background: #ffffff;
            color: #334155;
            text-decoration: none;
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.04);
            transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
        }

        .ivr-workspace-tab:hover {
            color: #0f172a;
            border-color: rgba(34, 197, 94, 0.35);
            box-shadow: 0 14px 28px rgba(15, 23, 42, 0.08);
            transform: translateY(-1px);
        }

        .ivr-workspace-tab.is-active {
            border-color: #9dc83e;
            background: linear-gradient(135deg, #f7fff0 0%, #ffffff 58%);
            box-shadow: 0 0 0 3px rgba(157, 200, 62, 0.14), 0 14px 32px rgba(15, 23, 42, 0.08);
        }

        .ivr-workspace-tab__icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 46px;
            height: 46px;
            border-radius: 8px;
            color: #ffffff;
            font-size: 22px;
            flex-shrink: 0;
        }

        .ivr-workspace-tab__body {
            min-width: 0;
            flex: 1;
        }

        .ivr-workspace-tab__label {
            display: block;
            color: #0f172a;
            font-weight: 800;
            line-height: 1.25;
        }

        .ivr-workspace-tab__hint {
            display: block;
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.3;
            margin-top: 2px;
        }

        .ivr-workspace-tab__count {
            color: #0f172a;
            font-size: 24px;
            font-weight: 800;
            line-height: 1;
        }

        @media (max-width: 1199.98px) {
            .ivr-workspace-switcher {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 767.98px) {
            .ivr-workspace-switcher {
                grid-template-columns: 1fr;
            }
        }

        .ivr-filter-card .card-body {
            padding: 24px 26px;
        }

        .ivr-filter-card .form-label {
            color: #0f172a;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .ivr-filter-card .form-select,
        .ivr-filter-btn {
            min-height: 46px;
        }

        .ivr-filter-form {
            display: grid;
            grid-template-columns: minmax(190px, 0.85fr) minmax(190px, 0.85fr) minmax(150px, 0.65fr) minmax(150px, 0.65fr) max-content;
            gap: 12px;
            align-items: end;
        }

        .ivr-filter-field {
            min-width: 0;
        }

        .ivr-filter-field--search {
            grid-column: 1 / -1;
            margin-bottom: 4px;
        }

        .ivr-search-box {
            position: relative;
            display: flex;
            align-items: center;
        }

        .ivr-search-box .ivr-search-icon {
            position: absolute;
            left: 14px;
            font-size: 17px;
            color: #94a3b8;
            pointer-events: none;
        }

        .ivr-search-input {
            padding-left: 40px;
            padding-right: 36px;
            min-height: 46px;
            border-radius: 8px;
            border-color: #e2e8f0;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .ivr-search-input:focus {
            border-color: #16a34a;
            box-shadow: 0 0 0 0.2rem rgba(22, 163, 74, 0.12);
        }

        .ivr-search-clear {
            position: absolute;
            right: 12px;
            border: none;
            background: transparent;
            color: #94a3b8;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            font-size: 12px;
        }

        .ivr-search-clear:hover {
            color: #475569;
            background: #f1f5f9;
        }

        .ivr-search-spinner {
            position: absolute;
            right: 14px;
            color: #16a34a;
        }

        .ivr-search-suggestions {
            display: none;
            position: absolute;
            top: calc(100% + 6px);
            left: 0;
            right: 0;
            z-index: 1050;
            background: #ffffff;
            border: 1px solid #e5ebf3;
            border-radius: 10px;
            box-shadow: 0 16px 36px rgba(15, 23, 42, 0.14);
            max-height: 340px;
            overflow-y: auto;
            padding: 6px;
        }

        .ivr-search-suggestions.show {
            display: block;
        }

        .ivr-search-suggestion {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 9px 10px;
            border-radius: 8px;
            cursor: pointer;
            color: #0f172a;
        }

        .ivr-search-suggestion:hover,
        .ivr-search-suggestion.is-active {
            background: #f0fdf4;
        }

        .ivr-search-suggestion .ivr-search-suggestion-name {
            font-weight: 700;
            font-size: 13.5px;
        }

        .ivr-search-suggestion .ivr-search-suggestion-meta {
            font-size: 12px;
            color: #64748b;
            display: flex;
            flex-wrap: wrap;
            gap: 4px 8px;
        }

        .ivr-search-suggestion .ivr-search-suggestion-meta span {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .ivr-search-suggestion-icon {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: rgba(22, 163, 74, 0.1);
            color: #16a34a;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 14px;
        }

        .ivr-search-empty,
        .ivr-search-hint {
            padding: 14px 10px;
            text-align: center;
            color: #94a3b8;
            font-size: 12.5px;
        }

        .ivr-filter-actions {
            display: flex;
            align-items: center;
            flex-wrap: nowrap;
            gap: 8px;
            justify-content: flex-end;
        }

        .ivr-filter-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border-radius: 6px;
            font-weight: 700;
            line-height: 1.1;
            padding: 0 14px;
            white-space: nowrap;
        }

        .ivr-filter-btn--primary {
            min-width: 108px;
        }

        .ivr-filter-btn--muted {
            color: #334155;
            background: #f8fafc;
            border-color: #eef2f7;
        }

        .ivr-filter-btn--muted:hover {
            color: #0f172a;
            background: #eef2f7;
            border-color: #e2e8f0;
        }

        .ivr-filter-btn--wide {
            min-width: 108px;
        }

        @media (max-width: 991.98px) {
            .ivr-filter-form {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .ivr-filter-actions {
                grid-column: 1 / -1;
                flex-wrap: wrap;
                justify-content: flex-start;
            }
        }

        @media (max-width: 767.98px) {
            .ivr-filter-form {
                grid-template-columns: 1fr;
            }

            .ivr-filter-actions {
                grid-column: auto;
            }
        }

        @media (max-width: 575.98px) {
            .ivr-filter-btn {
                flex: 1 1 calc(50% - 6px);
            }

            .ivr-filter-btn--wide {
                min-width: 0;
            }
        }

        .ivr-call-card {
            transition: box-shadow 0.2s ease;
        }

        .ivr-call-card:hover {
            box-shadow: 0 14px 30px rgba(15, 23, 42, 0.08);
        }

        .ivr-call-card.ivr-call-card--ongoing {
            border: 2px solid #f59e0b !important;
            background: linear-gradient(90deg, rgba(245, 158, 11, 0.07), #ffffff 14%);
            box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.10);
        }

        .ivr-call-card.ivr-call-card--missed {
            border-color: #ef4444 !important;
            border-left-color: #ef4444 !important;
        }

        .ivr-followup-brief {
            margin-top: 16px;
            border: 1px solid #bfdbfe;
            border-left: 4px solid #2563eb;
            border-radius: 8px;
            background: #f8fbff;
            padding: 14px;
        }

        .ivr-followup-brief__icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border-radius: 8px;
            background: #dbeafe;
            color: #1d4ed8;
            font-size: 20px;
            flex-shrink: 0;
        }

        .ivr-followup-brief__label {
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .ivr-followup-brief__value {
            color: #0f172a;
            font-weight: 700;
            line-height: 1.35;
        }

        .ivr-followup-brief__remark {
            color: #334155;
            line-height: 1.5;
            white-space: pre-line;
        }

        .ivr-followup-brief__status {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            border-radius: 999px;
            padding: 5px 10px;
            font-size: 12px;
            font-weight: 700;
        }

        .ivr-followup-brief__status.is-overdue {
            background: #fee2e2;
            color: #b91c1c;
        }

        .ivr-followup-brief__status.is-today {
            background: #fef3c7;
            color: #92400e;
        }

        .ivr-followup-brief__status.is-upcoming {
            background: #dcfce7;
            color: #166534;
        }

        .ivr-agent-row.is-editing {
            background: #f0fdf4;
            box-shadow: inset 3px 0 0 #22c55e;
        }

        .ivr-ongoing-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #92400e;
            background: #fef3c7;
            border: 1px solid #fcd34d;
        }

        .ivr-ongoing-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #f59e0b;
            box-shadow: 0 0 0 rgba(245, 158, 11, 0.5);
            animation: ivr-ongoing-pulse 1.5s infinite;
        }

        @keyframes ivr-ongoing-pulse {
            70% { box-shadow: 0 0 0 6px rgba(245, 158, 11, 0); }
            100% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); }
        }

        .ivr-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 15px;
            letter-spacing: 0.02em;
            flex-shrink: 0;
            box-shadow: 0 6px 14px rgba(16, 185, 129, 0.25);
        }

        .ivr-phone-link {
            color: #334155;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .ivr-phone-link:hover {
            color: #16a34a;
            text-decoration: none;
        }

        .ivr-detail-card {
            transition: box-shadow 0.2s ease, transform 0.2s ease;
        }

        .ivr-detail-card:hover {
            box-shadow: 0 12px 26px rgba(15, 23, 42, 0.08);
            transform: translateY(-2px);
        }

        .ivr-detail-card-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 10px;
            font-size: 18px;
            flex-shrink: 0;
        }

        .ivr-detail-card-icon--profile {
            color: #1d4ed8;
            background: rgba(29, 78, 216, 0.1);
        }

        .ivr-detail-card-icon--orders {
            color: #15803d;
            background: rgba(21, 128, 61, 0.1);
        }

        .ivr-detail-card-icon--address {
            color: #7c3aed;
            background: rgba(124, 58, 237, 0.1);
        }

        .ivr-detail-card-icon--products {
            color: #b45309;
            background: rgba(180, 83, 9, 0.1);
        }

        .ivr-quickfacts {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            padding: 0 18px 16px;
        }

        .ivr-quickfacts .chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #f8fafc;
            border: 1px solid rgba(148, 163, 184, 0.18);
            border-radius: 999px;
            padding: 4px 11px;
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            line-height: 1.4;
        }

        .ivr-quickfacts .chip i {
            font-size: 13px;
        }

        .ivr-quickfacts .chip.chip-muted {
            color: #94a3b8;
            font-weight: 600;
            background: transparent;
            border-style: dashed;
        }

        .ivr-order-history-item {
            border-top: 1px solid #f1f5f9 !important;
        }

        .ivr-order-history-item:first-child {
            border-top: none !important;
        }

        .ivr-recent-orders-carousel .carousel-inner {
            overflow: hidden;
            border-radius: 12px;
        }

        .ivr-recent-order-slide {
            padding: 0.85rem;
            border: 1px solid rgba(148, 163, 184, 0.16) !important;
            border-radius: 12px;
            background: #f8fbff;
        }

        .ivr-recent-orders-carousel__controls {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-top: 10px;
        }

        .ivr-recent-orders-carousel__controls .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            padding: 0;
            border-radius: 8px;
        }

        .ivr-recent-orders-carousel__count {
            min-width: 86px;
            color: #475569;
            font-size: 12px;
            font-weight: 800;
            text-align: center;
        }

        .ivr-address-carousel .carousel-inner {
            overflow: hidden;
            border-radius: 12px;
        }

        .ivr-address-slide {
            min-height: 148px;
            padding: 0.95rem;
            border: 1px solid rgba(148, 163, 184, 0.16);
            border-radius: 12px;
            background: #f8fbff;
        }

        .ivr-address-slide__head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 0.75rem;
        }

        .ivr-address-slide__label {
            color: #0f172a;
            font-size: 12px;
            font-weight: 800;
        }

        .ivr-address-slide__body {
            color: #334155;
            font-size: 0.95rem;
            font-weight: 700;
            line-height: 1.45;
            overflow-wrap: anywhere;
        }

        .ivr-address-slide__meta {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 0.75rem;
            color: #64748b;
            font-size: 12px;
            font-weight: 800;
        }

        .ivr-address-slide__meta i {
            color: #16a34a;
        }

        .ivr-address-carousel__controls {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-top: 10px;
        }

        .ivr-address-carousel__controls .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            padding: 0;
            border-radius: 8px;
        }

        .ivr-address-carousel__count {
            min-width: 104px;
            color: #475569;
            font-size: 12px;
            font-weight: 800;
            text-align: center;
        }

        .ivr-order-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
        }

        .ivr-order-meta-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 11.5px;
            font-weight: 600;
            color: #475569;
            background: #f8fafc;
            border: 1px solid rgba(148, 163, 184, 0.2);
            border-radius: 999px;
            padding: 3px 10px;
        }

        .ivr-order-meta-pill i {
            font-size: 12px;
            color: #64748b;
        }

        .ivr-order-meta-pill strong {
            font-weight: 700;
            color: #0f172a;
        }

        .ivr-order-meta-pill--link {
            color: #1d4ed8;
            background: rgba(29, 78, 216, 0.06);
            border-color: rgba(29, 78, 216, 0.18);
        }

        .ivr-order-meta-pill--link i {
            color: #1d4ed8;
        }

        .ivr-order-meta-sep {
            color: #94a3b8;
        }

        .ivr-order-payment-info {
            margin-top: 9px;
            padding: 9px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-left: 3px solid #16a34a;
            border-radius: 8px;
            background: #f8fafc;
        }

        .ivr-order-payment-info__head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 8px;
            margin-bottom: 8px;
        }

        .ivr-order-payment-info__title {
            color: #0f172a;
            font-size: 12px;
            font-weight: 800;
            line-height: 1.2;
        }

        .ivr-order-payment-info__grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px;
        }

        .ivr-order-payment-info__summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 7px 8px;
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-radius: 8px;
            background: #ffffff;
            color: #0f172a;
            font-size: 11px;
            font-weight: 800;
        }

        .ivr-order-payment-info__summary span {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .ivr-order-payment-info__summary a {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #16a34a;
            font-weight: 900;
            text-decoration: none;
            overflow-wrap: anywhere;
        }

        .ivr-order-payment-info__summary a:hover {
            color: #15803d;
            text-decoration: underline;
        }

        .ivr-order-payment-info__refs {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px;
            margin-top: 6px;
        }

        .ivr-order-payment-info__refs span {
            min-width: 0;
            padding: 6px 8px;
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-radius: 8px;
            background: #ffffff;
            color: #334155;
            font-size: 10.5px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .ivr-order-payment-info__refs strong {
            color: #64748b;
            font-weight: 800;
        }

        .ivr-order-payment-info__breakdown span {
            font-size: 11px;
        }

        .ivr-order-payment-info__breakdown strong {
            color: #0f172a;
        }

        .ivr-payment-details-toggle {
            display: inline-flex;
            align-items: center;
            margin-top: 8px;
            font-size: 11px;
            font-weight: 800;
        }

        .ivr-order-payment-info__field {
            min-width: 0;
            padding: 7px 8px;
            border: 1px solid rgba(15, 23, 42, 0.06);
            border-radius: 8px;
            background: #fff;
        }

        .ivr-order-payment-info__label {
            display: block;
            color: #64748b;
            font-size: 9.5px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .ivr-order-payment-info__value {
            display: block;
            margin-top: 2px;
            color: #0f172a;
            font-size: 11.5px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .ivr-recent-order-products {
            margin-top: 9px;
            padding: 9px;
            border: 1px solid rgba(34, 197, 94, 0.14);
            border-radius: 8px;
            background: #fbfefc;
        }

        .ivr-recent-order-products__head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 8px;
            color: #14532d;
            font-size: 12px;
            font-weight: 800;
        }

        .ivr-recent-order-products__head span:first-child {
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .ivr-recent-order-products__list {
            display: grid;
            gap: 6px;
            max-height: 156px;
            overflow-y: auto;
            padding-right: 2px;
        }

        .ivr-recent-order-products__item {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            padding: 8px;
            border: 1px solid rgba(148, 163, 184, 0.16);
            border-radius: 8px;
            background: #ffffff;
        }

        .ivr-recent-order-products__name {
            color: #0f172a;
            font-size: 12px;
            font-weight: 800;
            line-height: 1.3;
        }

        .ivr-recent-order-products__meta {
            color: #64748b;
            font-size: 10.5px;
            font-weight: 700;
            line-height: 1.35;
            margin-top: 2px;
        }

        .ivr-recent-order-products__amount {
            color: #14532d;
            font-size: 11.5px;
            font-weight: 800;
            white-space: nowrap;
        }

        @media (max-width: 575.98px) {
            .ivr-order-payment-info__grid {
                grid-template-columns: 1fr;
            }

            .ivr-order-payment-info__summary {
                align-items: flex-start;
                flex-direction: column;
            }

            .ivr-recent-order-products__item {
                flex-direction: column;
            }

            .ivr-recent-order-products__amount {
                white-space: normal;
            }
        }

        .call-action-modal .modal-content {
            border: none;
            border-radius: 16px;
            overflow: hidden;
        }

        .ivr-modal-header {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            padding: 20px 24px;
            border-bottom: none;
            color: #ffffff;
        }

        .ivr-modal-header .modal-title {
            color: #ffffff;
            font-weight: 700;
        }

        .ivr-modal-header .ivr-modal-subtitle {
            color: rgba(255, 255, 255, 0.85);
            font-size: 13px;
            margin-top: 2px;
        }

        .ivr-modal-header .ivr-avatar {
            background: rgba(255, 255, 255, 0.2);
            box-shadow: none;
        }

        .ivr-modal-header .btn-close {
            filter: brightness(0) invert(1);
            opacity: 0.85;
        }

        .ivr-modal-header .btn-close:hover {
            opacity: 1;
        }

        .ivr-modal-meta-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: rgba(255, 255, 255, 0.16);
            border-radius: 999px;
            padding: 3px 10px;
            font-size: 12px;
            font-weight: 600;
        }

        .ivr-step-title i.ivr-step-icon {
            font-size: 15px;
            color: #64748b;
            margin-right: 2px;
        }

        .ivr-form-section--lead { border-left: 3px solid #1d4ed8; }
        .ivr-form-section--customer { border-left: 3px solid #15803d; }
        .ivr-form-section--order { border-left: 3px solid #7c3aed; }
        .ivr-form-section--products { border-left: 3px solid #b45309; }
        .ivr-form-section--address { border-left: 3px solid #0891b2; }
        .ivr-form-section--outcome { border-left: 3px solid #be185d; }

        .ivr-action-card-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 8px;
            background: #f1f5f9;
            color: #64748b;
            font-size: 16px;
            flex-shrink: 0;
            transition: background 0.2s ease, color 0.2s ease;
        }

        .ivr-action-card:hover .ivr-action-card-icon,
        .ivr-action-card:has(input:checked) .ivr-action-card-icon {
            background: rgba(157, 200, 62, 0.2);
            color: #3f6212;
        }

        .ivr-order-summary-strip {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px dashed rgba(148, 163, 184, 0.35);
        }

        .ivr-order-summary-strip .chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #ffffff;
            border: 1px solid rgba(148, 163, 184, 0.25);
            border-radius: 999px;
            padding: 4px 11px;
            font-size: 12px;
            font-weight: 700;
            color: #334155;
        }

        .ivr-order-summary-strip .ivr-grand-total {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            padding: 8px 16px;
            font-size: 16px;
            font-weight: 700;
        }

        .call-action-modal .modal-footer {
            background: #f8fafc;
            border-top: 1px solid #eef2f7;
            padding: 16px 24px;
            --bs-modal-footer-gap: 1.25rem;
        }

        .call-action-modal .modal-footer .btn {
            padding: 10px 20px;
            font-weight: 600;
            border-radius: 8px;
        }

        .call-action-modal .modal-footer .btn-light {
            margin-right: auto;
        }
    </style>

    <div id="ivrQueueUpdateBanner" class="alert alert-primary d-none align-items-center justify-content-between gap-2 py-2 mb-3" role="alert">
        <span><i class="ti ti-bell-ringing me-1"></i>New call activity found — reloading…</span>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show py-2 mb-3" role="alert">
            <strong><i class="ti ti-alert-triangle me-1"></i>Call outcome could not be saved:</strong>
            <ul class="mb-0 ps-4">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @php
        $workspaceBaseFilters = array_filter([
            'assigned_to' => $filters['assigned_to'] ?: null,
            'date_from' => $filters['date_from'] ?: null,
            'date_to' => $filters['date_to'] ?: null,
            'search' => ($filters['search'] ?? '') ?: null,
        ]);
        $workspaceTabs = [
            [
                'status' => 'answered',
                'label' => 'Call Answered',
                'hint' => 'Connected conversations ready for action',
                'icon' => 'ti ti-phone-check',
                'color' => '#2fbf83',
                'count' => $workspaceSummary['answered'] ?? 0,
            ],
            [
                'status' => 'missed',
                'label' => 'Missed Calls',
                'hint' => 'Unanswered calls that need attention',
                'icon' => 'ti ti-phone-off',
                'color' => '#ef4444',
                'count' => $workspaceSummary['missed'] ?? 0,
            ],
            [
                'status' => 'follow_up',
                'label' => 'Follow Up',
                'hint' => 'Callbacks and reminders that need attention',
                'icon' => 'ti ti-calendar-time',
                'color' => '#0f766e',
                'count' => $workspaceSummary['follow_up'] ?? 0,
            ],
            [
                'status' => 'action_taken',
                'label' => 'Action Taken',
                'hint' => 'Missed or answered calls with saved outcomes',
                'icon' => 'ti ti-clipboard-check',
                'color' => '#2563eb',
                'count' => $workspaceSummary['action_taken'] ?? 0,
            ],
        ];
    @endphp
    <div class="ivr-workspace-switcher" aria-label="Calls workspace">
        @foreach ($workspaceTabs as $tab)
            <a
                href="{{ route('ecommerce.calling-queue', array_filter($workspaceBaseFilters + ['status' => $tab['status']])) }}"
                class="ivr-workspace-tab {{ $filters['status'] === $tab['status'] ? 'is-active' : '' }}"
            >
                <span class="ivr-workspace-tab__icon" style="background: {{ $tab['color'] }};">
                    <i class="{{ $tab['icon'] }}"></i>
                </span>
                <span class="ivr-workspace-tab__body">
                    <span class="ivr-workspace-tab__label">{{ $tab['label'] }}</span>
                    {{-- @if (! empty($tab['hint']))
                        <span class="ivr-workspace-tab__hint">{{ $tab['hint'] }}</span>
                    @endif --}}
                </span>
                <span class="ivr-workspace-tab__count">{{ number_format($tab['count']) }}</span>
            </a>
        @endforeach
    </div>

    <div class="card mb-3 ivr-filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('ecommerce.calling-queue') }}" class="ivr-filter-form" id="ivrFilterForm">
                <div class="ivr-filter-field ivr-filter-field--search">
                    <label class="form-label">Search</label>
                    <div class="ivr-search-box">
                        <i class="ti ti-search ivr-search-icon"></i>
                        <input
                            type="text"
                            name="search"
                            id="ivrGlobalSearch"
                            class="form-control ivr-search-input"
                            placeholder="Search by customer name, phone, order ref or call ref…"
                            autocomplete="off"
                            value="{{ $filters['search'] ?? '' }}"
                        >
                        <button type="button" class="ivr-search-clear {{ ($filters['search'] ?? '') === '' ? 'd-none' : '' }}" aria-label="Clear search">
                            <i class="ti ti-x"></i>
                        </button>
                        <div class="ivr-search-spinner d-none"><span class="spinner-border spinner-border-sm"></span></div>
                        <div class="ivr-search-suggestions" id="ivrSearchSuggestions"></div>
                    </div>
                </div>
                <div class="ivr-filter-field">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="" @selected($filters['status'] === '')>All Calls</option>
                        <option value="missed" @selected($filters['status'] === 'missed')>Missed</option>
                        <option value="answered" @selected($filters['status'] === 'answered')>Answered</option>
                        <option value="handled" @selected($filters['status'] === 'handled')>Handled</option>
                        <option value="assigned_calls" @selected($filters['status'] === 'assigned_calls')>Not handled</option>
                        <option value="payment_pending" @selected($filters['status'] === 'payment_pending')>Payment pending</option>
                        <option value="payment_done" @selected($filters['status'] === 'payment_done')>Payment Done</option>
                        <option value="pay_later" @selected($filters['status'] === 'pay_later')>Pay Later</option>
                        <option value="paid_partially" @selected($filters['status'] === 'paid_partially')>Paid Partially</option>
                        <option value="payment_link_generated" @selected($filters['status'] === 'payment_link_generated')>Payment Link generated</option>
                        <option value="follow_up" @selected($filters['status'] === 'follow_up')>Follow up</option>
                        <option value="action_taken" @selected($filters['status'] === 'action_taken')>Action Taken</option>
                        <option value="cancelled" @selected($filters['status'] === 'cancelled')>Cancelled</option>
                    </select>
                </div>
                <div class="ivr-filter-field">
                    <label class="form-label">Executive</label>
                    <select name="assigned_to" class="form-select">
                        <option value="">All Executives</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected($filters['assigned_to'] == $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ivr-filter-field">
                    <label class="form-label">Date From</label>
                    <input type="date" name="date_from" class="form-control" value="{{ $filters['date_from'] }}">
                </div>
                <div class="ivr-filter-field">
                    <label class="form-label">Date To</label>
                    <input type="date" name="date_to" class="form-control" value="{{ $filters['date_to'] }}">
                </div>
                <div class="ivr-filter-actions">
                    <button type="submit" class="btn btn-success ivr-filter-btn ivr-filter-btn--primary">
                        <i class="ti ti-filter me-1"></i>Apply
                    </button>
                    <a href="{{ route('ecommerce.calling-queue') }}" class="btn btn-light ivr-filter-btn ivr-filter-btn--muted">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    {{-- <div class="alert alert-info d-flex align-items-start gap-2">
        <i class="ti ti-webhook fs-20 mt-1"></i>
        <div>
            <div><strong>IVR Webhook:</strong> Share this URL with the IVR provider.</div>
            <code>{{ url('/webhook') }}?mobileno=#CNUM#&Time=#START#&VMN=#VMN#&END=#END#&DURATION=#DURATION#&EXENO=#EXENO#&RFN=#RFN#&STAT=#STAT#&REC=#REC#</code>
        </div>
    </div> --}}

    <div class="row g-3">
        @forelse ($calls as $call)
            @php
                $customer = $call->customer;
                $order = $call->order ?: $customer?->orders?->first();
                $paymentAction = $call->actions->whereIn('action', ['pay_now', 'partial_payment'])->last();
                $paymentLink = $paymentAction?->paymentLink ?: $call->actions->pluck('paymentLink')->filter()->last();
                $paymentStatusValue = $order?->payment_status instanceof \BackedEnum
                    ? $order->payment_status->value
                    : (string) ($order?->payment_status ?? 'pending');
                $addressLocked = in_array($paymentStatusValue, ['paid', 'authorized'], true);
                $paymentOption = (string) data_get($order?->raw_payload, 'payment_option', $paymentAction?->action);
                $isPartialPayment = in_array($paymentOption, ['partial_payment', 'pay_partial'], true) || $paymentAction?->action === 'partial_payment';
                $paymentLinkAmount = (float) ($paymentLink?->amount ?? data_get($order?->raw_payload, 'payment_link_amount', 0));
                $partialAmount = (float) data_get($order?->raw_payload, 'partial_paid_amount', data_get($order?->raw_payload, 'partial_payment_requested_amount', $isPartialPayment ? $paymentLinkAmount : 0));
                $balanceAmount = (float) data_get($order?->raw_payload, 'balance_amount', $isPartialPayment && $order ? max(0, (float) $order->grand_total - $partialAmount) : 0);
                $paymentBadge = match (true) {
                    $paymentStatusValue === 'paid' => ['Paid', 'success'],
                    $paymentStatusValue === 'authorized' => ['Partially Paid', 'info'],
                    $isPartialPayment && $paymentLink => ['Partial Link Generated', 'warning text-dark'],
                    $paymentLink => ['Full Link Generated', 'primary'],
                    $paymentOption === 'cod' => ['COD Pending', 'warning text-dark'],
                    default => [str($paymentStatusValue ?: 'pending')->replace('_', ' ')->title()->toString(), 'secondary'],
                };
                $isHandled = (bool) $call->handled_at;
                $callStatusValue = $call->status instanceof \BackedEnum ? $call->status->value : $call->status;
                $callStatusValue = is_string($callStatusValue) ? strtolower($callStatusValue) : $callStatusValue;
                $isOngoing = $callStatusValue === 'answered' && ! $call->ended_at;
                $isMissed = in_array($callStatusValue, \App\Models\IvrCall::missedStatuses(), true);
                $statusColor = $isHandled ? 'success' : ($call->assigned_to ? 'primary' : 'warning');
                $borderColor = match (true) {
                    $isMissed => 'danger',
                    in_array($callStatusValue, \App\Models\IvrCall::answeredStatuses(), true) => 'success',
                    default => $statusColor,
                };
                $orderItems = $order?->items ?? collect();
                $orderItemCount = $orderItems->count();
                $orderQuantity = $orderItems->sum('quantity');
                $firstOrderItem = $orderItems->first();
                $productsCollapseId = 'callProducts'.$call->id;
                $displayedCallTime = ($call->started_at ?: $call->created_at)?->timezone(config('app.timezone'));
                $customerOrders = $customer?->orders?->sortByDesc(fn ($o) => $o->ordered_at)->values() ?? collect();
                $recentOrders = $customerOrders;
                $lastOrder = $customerOrders->first();
                $productSourceOrders = $customerOrders->isNotEmpty() ? $customerOrders : collect([$order])->filter();
                $priceDisplayService = app(\App\Services\OrderItemPriceDisplayService::class);
                $productDetailsByOrderId = $productSourceOrders->mapWithKeys(function ($productOrder) use ($priceDisplayService) {
                    $items = ($productOrder?->items ?? collect())->map(function ($item) use ($productOrder, $priceDisplayService) {
                        $displayPrice = $priceDisplayService->forItem($item, $productOrder);

                        return [
                            'name' => $item->name ?: $item->productVariant?->name ?: $item->product?->name ?: 'Product',
                            'sku' => $item->sku ?: $item->productVariant?->sku ?: $item->product?->sku ?: '-',
                            'quantity' => (int) $item->quantity,
                            'unit' => (float) $displayPrice['unit_price'],
                            'discount' => (float) $displayPrice['discount_total'],
                            'gst_rate' => $displayPrice['gst_rate'],
                            'tax_included' => (bool) $displayPrice['tax_included'],
                            'tax' => (float) $displayPrice['tax_total'],
                            'total' => (float) $displayPrice['total'],
                        ];
                    })->values()->all();

                    return [(string) $productOrder->id => [
                        'order_number' => $productOrder->order_number,
                        'item_count' => count($items),
                        'items' => $items,
                    ]];
                })->all();
                $paidPaymentStatuses = [\App\Enums\PaymentStatus::Paid->value, \App\Enums\PaymentStatus::Authorized->value];
                $totalSpent = $customerOrders->sum(fn ($o) => $o->payments->sum(function ($payment) use ($paidPaymentStatuses): float {
                    $status = $payment->status instanceof \BackedEnum ? $payment->status->value : (string) $payment->status;

                    return in_array($status, $paidPaymentStatuses, true) ? (float) $payment->amount : 0.0;
                }));
                $customerAddresses = $customer?->addresses ?? collect();
                $customerSince = $customer?->created_at?->format('d M Y');
                $leadStatus = $call->outcome ? str($call->outcome)->replace('_', ' ')->title() : 'New call';
                $orderShippingAddress = $order?->shippingAddress;
                $orderStatus = $order?->status instanceof \BackedEnum ? $order->status->value : ($order?->status ?: 'pending');
                $paymentStatus = $order?->payment_status instanceof \BackedEnum ? $order->payment_status->value : ($order?->payment_status ?: 'pending');
                $orderSource = $order?->source ?: 'N/A';
                $orderChannel = $order?->channel?->name ?: 'N/A';
                $customerPhoneRaw = $customer?->phone ?: $call->customer_number;
                $customerPhoneTel = $customerPhoneRaw ? preg_replace('/\s+/', '', (string) $customerPhoneRaw) : null;
                $customerInitials = $customer?->name
                    ? collect(preg_split('/\s+/', trim($customer->name)))->filter()->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->take(2)->implode('')
                    : '?';
                $isReturningCustomer = $customerOrders->count() > 0;
                $latestFollowUp = $call->actions
                    ->where('action', 'follow_up')
                    ->sortByDesc(fn ($action) => $action->followup_at ?: $action->created_at)
                    ->first();
                $followUpAt = $latestFollowUp?->followup_at?->timezone(config('app.timezone'));
                $followUpStatus = null;

                if ($followUpAt) {
                    $followUpStatus = $followUpAt->isPast()
                        ? ['Overdue', 'is-overdue', 'ti ti-alert-circle']
                        : ($followUpAt->isToday()
                            ? ['Due Today', 'is-today', 'ti ti-calendar-time']
                            : ['Upcoming', 'is-upcoming', 'ti ti-clock']);
                }
            @endphp
            <div class="col-12">
                <div class="card mb-0 ivr-call-card {{ $isMissed ? 'ivr-call-card--missed' : '' }} {{ $isOngoing ? 'ivr-call-card--ongoing' : 'border-start border-4 border-'.$borderColor }}" data-call-id="{{ $call->id }}">
                    <div class="card-body">
                        <div class="row g-3 align-items-start">
                            <div class="col-xl-3 col-md-6">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-{{ $statusColor }}">{{ $isHandled ? 'Handled' : ($call->assigned_to ? 'Assigned' : 'Unassigned') }}</span>
                                    @if ($isOngoing)
                                        <span class="badge ivr-ongoing-badge"><span class="ivr-ongoing-dot"></span>Ongoing</span>
                                    @endif
                                    <span class="text-muted small">{{ $displayedCallTime?->format('d M Y, h:i A') }}</span>
                                </div>
                                <h5 class="mb-1">{{ $call->customer_number ?: 'Unknown Number' }}</h5>
                                <div class="text-muted small">Ref: {{ $call->call_reference ?: '-' }}</div>
                                <div class="text-muted small">Status: {{ str($callStatusValue ?: 'received')->replace('_', ' ')->title() }}</div>
                            </div>

                            <div class="col-xl-3 col-md-6">
                                <div class="d-flex align-items-start gap-2">
                                    <span class="ivr-avatar">{{ $customerInitials }}</span>
                                    <div class="min-w-0">
                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                            <span class="fw-semibold ivr-customer-name">{{ $customer?->name ?? 'New customer' }}</span>
                                            <span class="badge bg-{{ $isReturningCustomer ? 'success' : 'light text-dark border' }}">{{ $isReturningCustomer ? 'Returning' : 'New Lead' }}</span>
                                        </div>
                                        <div class="text-muted small">{{ $customer?->email ?: 'Email not available' }}</div>
                                        @if ($customerPhoneTel)
                                            <a href="tel:{{ $customerPhoneTel }}" class="small ivr-phone-link">
                                                <i class="ti ti-phone fs-14"></i>{{ $customerPhoneRaw }}
                                            </a>
                                        @else
                                            <div class="text-muted small">Phone not available</div>
                                        @endif
                                        <div class="mt-2 d-flex flex-wrap gap-2">
                                            <span class="badge bg-light text-dark border">{{ $customerOrders->count() }} previous order{{ $customerOrders->count() === 1 ? '' : 's' }}</span>
                                            @if ($totalSpent > 0)
                                                <span class="badge bg-light text-dark border">Rs. {{ number_format($totalSpent, 0) }} lifetime</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-xl-3 col-md-6">
                                <div class="fw-semibold">Executive</div>
                                <div>{{ $call->assignee?->name ?? 'No available executive' }}</div>
                                @if ($call->fallbackFrom)
                                    <div class="text-warning small">Fallback from {{ $call->fallbackFrom->name }}</div>
                                @endif
                                <div class="text-muted small">Executive No: {{ $call->executive_number ?: '-' }}</div>
                                <div class="text-muted small">Virtual No: {{ $call->virtual_number ?: '-' }}</div>
                            </div>

                            <div class="col-xl-3 col-md-6 text-xl-end">
                                @if ($order)
                                    <div class="mb-2">
                                        <a href="{{ route('orders.show', $order) }}" class="btn btn-sm btn-outline-success">
                                            {{ $order->order_number }} / Rs. {{ number_format($order->grand_total, 2) }}
                                        </a>
                                    </div>
                                @endif
                                @if ($paymentLink)
                                    <div class="mb-2">
                                        <a href="{{ $paymentLink->url }}" target="_blank" class="btn btn-sm btn-outline-success">
                                            <i class="ti ti-link me-1"></i>Payment Link
                                        </a>
                                    </div>
                                @endif
                                @if ($order)
                                    <div class="small text-xl-end">
                                        <span class="badge bg-{{ $paymentBadge[1] }}">{{ $paymentBadge[0] }}</span>
                                        @if ($paymentLink)
                                            <div class="text-muted mt-1">
                                                Link: Rs. {{ number_format($paymentLinkAmount, 2) }}
                                                <span class="text-capitalize">({{ str($paymentLink->status instanceof \BackedEnum ? $paymentLink->status->value : $paymentLink->status)->replace('_', ' ') }})</span>
                                            </div>
                                        @endif
                                        @if ($isPartialPayment)
                                            <div class="text-muted">
                                                Partial: Rs. {{ number_format($partialAmount, 2) }}
                                                / Balance: Rs. {{ number_format($balanceAmount, 2) }}
                                            </div>
                                        @endif
                                    </div>
                                @endif
                                @if ($call->recording_file)
                                    <div class="mb-2">
                                        <a href="{{ $call->recording_file }}" target="_blank" class="btn btn-sm btn-light">
                                            <i class="ti ti-player-play me-1"></i>Recording
                                        </a>
                                    </div>
                                @endif
                                @if (user_can(['orders.verify', 'leads.followups.manage', 'leads.cancel']))
                                    <button type="button" class="btn btn-gradient-success btn-sm" data-bs-toggle="modal" data-bs-target="#callActionModal{{ $call->id }}">
                                        <i class="ti ti-edit me-1"></i>Handle Call
                                    </button>
                                @endif
                            </div>
                        </div>

                        @if ($latestFollowUp)
                            <div class="ivr-followup-brief">
                                <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
                                    <div class="d-flex align-items-start gap-3 min-w-0">
                                        <span class="ivr-followup-brief__icon"><i class="ti ti-calendar-time"></i></span>
                                        <div class="min-w-0">
                                            <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                                                <div class="fw-bold">Follow-up Brief</div>
                                                @if ($followUpStatus)
                                                    <span class="ivr-followup-brief__status {{ $followUpStatus[1] }}">
                                                        <i class="{{ $followUpStatus[2] }}"></i>{{ $followUpStatus[0] }}
                                                    </span>
                                                @endif
                                            </div>
                                            <div class="row g-3">
                                                <div class="col-md-4">
                                                    <div class="ivr-followup-brief__label">Next follow-up</div>
                                                    <div class="ivr-followup-brief__value">
                                                        {{ $followUpAt?->format('d M Y, h:i A') ?? 'Date not set' }}
                                                    </div>
                                                </div>
                                                <div class="col-md-8">
                                                    <div class="ivr-followup-brief__label">Last remark / what to follow up</div>
                                                    <div class="ivr-followup-brief__remark">
                                                        {{ $latestFollowUp->remarks ?: 'No remarks were saved for this follow-up.' }}
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="text-muted small mt-2">
                                                Saved by {{ $latestFollowUp->user?->name ?? 'System' }}
                                                @if ($latestFollowUp->created_at)
                                                    on {{ $latestFollowUp->created_at->timezone(config('app.timezone'))->format('d M Y, h:i A') }}
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                    @if (user_can('leads.followups.manage'))
                                        <div class="d-flex align-items-center gap-2 flex-wrap flex-shrink-0">
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-success ivr-followup-edit-btn"
                                            data-action-url="{{ route('ivr.calls.actions.store', $call) }}"
                                            data-customer-name="{{ $customer?->name ?? 'Lead Customer' }}"
                                            data-followup-id="{{ $latestFollowUp->id }}"
                                            data-followup-at="{{ $followUpAt?->format('Y-m-d\TH:i') }}"
                                            data-followup-remarks="{{ $latestFollowUp->remarks }}"
                                        >
                                            <i class="ti ti-edit me-1"></i>Update Follow-up
                                        </button>
                                        <form method="POST" action="{{ route('ivr.calls.actions.store', $call) }}" class="ivr-cancel-followup-form" data-customer-name="{{ $customer?->name ?? 'Lead Customer' }}">
                                            @csrf
                                            <input type="hidden" name="action" value="cancel_follow_up">
                                            <input type="hidden" name="lead_type" value="inquiry">
                                            <input type="hidden" name="followup_action_id" value="{{ $latestFollowUp->id }}">
                                            <input type="hidden" name="remarks" value="Follow-up cancelled.">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="ti ti-circle-x me-1"></i>Cancel Follow-up
                                            </button>
                                        </form>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endif

                        <div class="row g-3 mt-3 ivr-customer-detail-panel">
                            <div class="col-lg-4">
                                <div class="card border-0 shadow-sm h-100 ivr-detail-card">
                                    <div class="card-header bg-white border-bottom-0 d-flex align-items-center justify-content-between">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="ivr-detail-card-icon ivr-detail-card-icon--profile"><i class="ti ti-user"></i></span>
                                            <div>
                                                <h6 class="mb-1">Customer Profile</h6>
                                                <small class="text-muted">Complete customer summary</small>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-{{ $isReturningCustomer ? 'success' : 'light text-dark' }}">{{ $customer ? 'Existing' : 'New' }}</span>
                                            <button class="btn btn-sm btn-outline-success ivr-collapse-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#customerProfileCollapse{{ $call->id }}" aria-expanded="false" aria-controls="#customerProfileCollapse{{ $call->id }}">
                                                <i class="ti ti-chevron-down"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="ivr-quickfacts">
                                        <span class="chip"><i class="ti ti-shopping-bag"></i>{{ $customerOrders->count() }} order{{ $customerOrders->count() === 1 ? '' : 's' }}</span>
                                        <span class="chip"><i class="ti ti-currency-rupee"></i>Rs. {{ number_format($totalSpent, 0) }} spent</span>
                                        <span class="chip"><i class="ti ti-calendar"></i>Since {{ $customerSince ?: '-' }}</span>
                                    </div>
                                    <div class="collapse" id="customerProfileCollapse{{ $call->id }}">
                                        <div class="card-body">
                                            <div class="fw-semibold fs-5">{{ $customer?->name ?? 'Unknown Customer' }}</div>
                                            <div class="text-muted mb-3">{{ $customer?->email ?: 'Email not available' }}</div>
                                            <div class="d-flex flex-wrap gap-2 mb-3">
                                                <span class="badge bg-light border text-dark">Phone: {{ $customer?->phone ?: $call->customer_number }}</span>
                                                @if($customer?->alternate_phone)
                                                    <span class="badge bg-light border text-dark">Alternate: {{ $customer->alternate_phone }}</span>
                                                @endif
                                            </div>
                                            <div class="row g-2 mb-3">
                                                <div class="col-6">
                                                    <div class="text-muted small">Lead status</div>
                                                    <div class="fw-semibold">{{ $leadStatus }}</div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="text-muted small">Reference</div>
                                                    <div class="fw-semibold">{{ $call->call_reference ?: '-' }}</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="card border-0 shadow-sm h-100 ivr-detail-card">
                                    <div class="card-header bg-white border-bottom-0 d-flex align-items-center justify-content-between">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="ivr-detail-card-icon ivr-detail-card-icon--orders"><i class="ti ti-shopping-cart"></i></span>
                                            <div>
                                                <h6 class="mb-1">Recent Orders</h6>
                                                <small class="text-muted">Latest customer orders</small>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-success">{{ $customerOrders->count() }} total</span>
                                            <button class="btn btn-sm btn-outline-success ivr-collapse-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#recentOrdersCollapse{{ $call->id }}" aria-expanded="false" aria-controls="recentOrdersCollapse{{ $call->id }}">
                                                <i class="ti ti-chevron-down"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="ivr-quickfacts">
                                        @if ($lastOrder)
                                            <span class="chip"><i class="ti ti-receipt"></i>{{ $lastOrder->order_number }}</span>
                                            <span class="chip"><i class="ti ti-currency-rupee"></i>Rs. {{ number_format($lastOrder->grand_total, 2) }}</span>
                                            <span class="chip"><i class="ti ti-flag"></i>{{ str($lastOrder->status instanceof \BackedEnum ? $lastOrder->status->value : ($lastOrder->status ?: 'pending'))->replace('_', ' ')->title() }}</span>
                                            <span class="chip"><i class="ti ti-calendar"></i>{{ $lastOrder->ordered_at?->format('d M Y') ?: '-' }}</span>
                                        @else
                                            <span class="chip chip-muted">No previous orders</span>
                                        @endif
                                    </div>
                                    <div class="collapse" id="recentOrdersCollapse{{ $call->id }}">
                                        <div class="card-body">
                                            @if($recentOrders->isEmpty())
                                                <div class="text-muted">No previous orders found for this customer.</div>
                                            @else
                                                <div id="recentOrdersCarousel{{ $call->id }}" class="carousel slide ivr-recent-orders-carousel" data-bs-ride="false" data-bs-interval="false">
                                                    <div class="carousel-inner">
                                                    @foreach($recentOrders as $recentOrder)
                                                        @php
                                                            $linkAction = $recentOrder->actions
                                                                ->whereIn('action', ['pay_now', 'partial_payment'])
                                                                ->whereNotNull('payment_link_id')
                                                                ->sortByDesc('created_at')
                                                                ->first();
                                                            $recentPaymentLink = $linkAction?->paymentLink;
                                                            $recentPayment = $recentOrder->payments->sortByDesc('created_at')->first();
                                                            $recentPaymentStatus = $recentPayment?->status instanceof \BackedEnum
                                                                ? $recentPayment->status->value
                                                                : (string) ($recentPayment?->status ?? '');
                                                            $recentPaidAmount = (float) $recentOrder->payments->sum('amount');
                                                            $recentOrderTotal = (float) $recentOrder->grand_total;
                                                            $recentBalanceAmount = max(0, $recentOrderTotal - $recentPaidAmount);
                                                            $isRecentPartialPaid = $recentPaidAmount > 0 && $recentBalanceAmount > 0;
                                                            $recentPaymentBadge = match (true) {
                                                                $isRecentPartialPaid => ['Partially Paid', 'info'],
                                                                $recentPaidAmount > 0 => ['Payment Done', 'success'],
                                                                $recentPaymentLink !== null => [$recentPaymentLink->statusLabel(), $recentPaymentLink->statusClass()],
                                                                $recentPayment !== null => [str($recentPaymentStatus)->replace('_', ' ')->title()->toString(), 'success'],
                                                                default => ['Payment Pending', 'warning text-dark'],
                                                            };
                                                            $canOpenRecentPaymentLink = $recentPaymentLink?->canOpenForPayment() ?? false;
                                                            $paymentDetailsCollapseId = 'recentPaymentDetails'.$call->id.'_'.$recentOrder->id;
                                                            $canVerifyRecentPayuPayment = $recentPaymentLink
                                                                && $recentPaymentLink->provider === 'payu'
                                                                && filled($recentPaymentLink->link_id)
                                                                && user_can('orders.verify');
                                                        @endphp
                                                        <div class="carousel-item {{ $loop->first ? 'active' : '' }}">
                                                            <div class="ivr-order-history-item ivr-recent-order-slide">
                                                            <a href="{{ route('orders.show', $recentOrder) }}" class="d-flex justify-content-between align-items-start text-decoration-none text-body">
                                                                <div>
                                                                    <div class="fw-semibold">{{ $recentOrder->order_number }}</div>
                                                                    <div class="text-muted small">{{ $recentOrder->ordered_at?->format('d M Y') ?: '-' }}</div>
                                                                </div>
                                                                <div class="text-end">
                                                                    <div class="badge bg-light text-dark border">Rs. {{ number_format($recentOrder->grand_total, 2) }}</div>
                                                                    <div class="text-muted small mt-1">{{ str($recentOrder->status instanceof \BackedEnum ? $recentOrder->status->value : ($recentOrder->status ?: 'pending'))->replace('_', ' ')->title() }}</div>
                                                                </div>
                                                            </a>
                                                            <div class="ivr-order-meta">
                                                                <span class="ivr-order-meta-pill">
                                                                    <i class="ti ti-headset"></i>
                                                                    Handled by <strong>{{ $recentOrder->assignee?->name ?? 'Unassigned' }}</strong>
                                                                </span>
                                                                @if($linkAction)
                                                                    <span class="ivr-order-meta-pill ivr-order-meta-pill--link">
                                                                        <i class="ti ti-link"></i>
                                                                        Link by <strong>{{ $linkAction->user?->name ?? 'System' }}</strong>
                                                                        <span class="ivr-order-meta-sep">&middot;</span>
                                                                        {{ $linkAction->created_at?->format('d M Y, h:i A') ?: '-' }}
                                                                    </span>
                                                                @endif
                                                            </div>
                                                            @php
                                                                $recentOrderItems = $recentOrder->items ?? collect();
                                                            @endphp
                                                            <div class="ivr-recent-order-products">
                                                                <div class="ivr-recent-order-products__head">
                                                                    <span><i class="ti ti-package"></i>Order products</span>
                                                                    <span class="badge bg-light text-success border">{{ $recentOrderItems->count() }} item{{ $recentOrderItems->count() === 1 ? '' : 's' }}</span>
                                                                </div>
                                                                @if ($recentOrderItems->isEmpty())
                                                                    <div class="text-muted small">No products added to this order.</div>
                                                                @else
                                                                    <div class="ivr-recent-order-products__list">
                                                                        @foreach ($recentOrderItems as $recentOrderItem)
                                                                            @php
                                                                                $recentItemName = $recentOrderItem->name
                                                                                    ?: $recentOrderItem->productVariant?->name
                                                                                    ?: $recentOrderItem->product?->name
                                                                                    ?: 'Product';
                                                                                $recentItemSku = $recentOrderItem->sku
                                                                                    ?: $recentOrderItem->productVariant?->sku
                                                                                    ?: $recentOrderItem->product?->sku
                                                                                    ?: '-';
                                                                                $recentItemQuantity = (int) $recentOrderItem->quantity;
                                                                                $recentItemTotal = (float) ($recentOrderItem->line_total ?: ((float) $recentOrderItem->unit_price * max(1, $recentItemQuantity)));
                                                                            @endphp
                                                                            <div class="ivr-recent-order-products__item">
                                                                                <div class="min-w-0">
                                                                                    <div class="ivr-recent-order-products__name">{{ $recentItemName }}</div>
                                                                                    <div class="ivr-recent-order-products__meta">SKU: {{ $recentItemSku }} &middot; Qty: {{ $recentItemQuantity }}</div>
                                                                                </div>
                                                                                <div class="ivr-recent-order-products__amount">Rs. {{ number_format($recentItemTotal, 2) }}</div>
                                                                            </div>
                                                                        @endforeach
                                                                    </div>
                                                                @endif
                                                            </div>
                                                            @if ($recentPaymentLink || $recentPayment)
                                                                <div class="ivr-order-payment-info">
                                                                    <div class="ivr-order-payment-info__head">
                                                                        <div>
                                                                            <div class="ivr-order-payment-info__title">Payment tracking</div>
                                                                            <div class="text-muted small">
                                                                                {{ $recentPaymentLink ? 'Link generated '.$recentPaymentLink->created_at?->format('d M Y, h:i A') : 'Gateway payment recorded' }}
                                                                            </div>
                                                                        </div>
                                                                        <span class="badge bg-{{ $recentPaymentBadge[1] }}">{{ $recentPaymentBadge[0] }}</span>
                                                                </div>
                                                                    <div class="ivr-order-payment-info__summary">
                                                                        @if ($canOpenRecentPaymentLink)
                                                                            <a href="{{ $recentPaymentLink->url }}" target="_blank" rel="noopener" title="Open pending payment link">
                                                                                <i class="ti ti-link"></i>{{ $recentPaymentLink->providerReference() }}
                                                                            </a>
                                                                        @else
                                                                            <span><i class="ti ti-receipt"></i>{{ $recentPaymentLink?->providerReference() ?: ($recentPayment?->provider_order_id ?: '-') }}</span>
                                                                        @endif
                                                                        <span>{{ $recentPayment ? ($recentPayment->currency ?: 'INR').' '.number_format((float) $recentPayment->amount, 2) : ($recentPaymentLink ? 'Rs. '.number_format((float) $recentPaymentLink->amount, 2) : '-') }}</span>
                                                                    </div>
                                                                    <div class="ivr-order-payment-info__refs">
                                                                        <span><strong>mihpayid:</strong> {{ $recentPayment?->mihpayid() ?: '-' }}</span>
                                                                        <span><strong>Bank Ref:</strong> {{ $recentPayment?->bankReferenceNumber() ?: '-' }}</span>
                                                                    </div>
                                                                    @if ($isRecentPartialPaid)
                                                                        <div class="ivr-order-payment-info__refs ivr-order-payment-info__breakdown">
                                                                            <span><strong>Paid:</strong> Rs. {{ number_format($recentPaidAmount, 2) }}</span>
                                                                            <span><strong>Balance COD:</strong> Rs. {{ number_format($recentBalanceAmount, 2) }}</span>
                                                                        </div>
                                                                    @endif
                                                                    <div class="d-flex flex-wrap gap-2 mt-2">
                                                                        @if ($canVerifyRecentPayuPayment)
                                                                            <form method="POST" action="{{ route('ivr.verify-payu-payment', ['order' => $recentOrder->id]) }}">
                                                                                @csrf
                                                                                <input type="hidden" name="link_id" value="{{ $recentPaymentLink->link_id }}">
                                                                                <button type="submit" class="btn btn-sm btn-outline-primary">
                                                                                    <i class="ti ti-credit-card-check me-1"></i>Verify Payment
                                                                                </button>
                                                                            </form>
                                                                        @endif
                                                                        <button class="btn btn-sm btn-outline-success ivr-payment-details-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#{{ $paymentDetailsCollapseId }}" aria-expanded="false" aria-controls="{{ $paymentDetailsCollapseId }}">
                                                                            <i class="ti ti-list-details me-1"></i>Details
                                                                        </button>
                                                                    </div>
                                                                    <div class="collapse mt-2" id="{{ $paymentDetailsCollapseId }}">
                                                                    <div class="ivr-order-payment-info__grid">
                                                                        <div class="ivr-order-payment-info__field">
                                                                            <span class="ivr-order-payment-info__label">PayU Txn / Link Ref</span>
                                                                            <span class="ivr-order-payment-info__value">{{ $recentPaymentLink?->providerReference() ?: ($recentPayment?->provider_order_id ?: '-') }}</span>
                                                                        </div>
                                                                        <div class="ivr-order-payment-info__field">
                                                                            <span class="ivr-order-payment-info__label">mihpayid</span>
                                                                            <span class="ivr-order-payment-info__value">{{ $recentPayment?->mihpayid() ?: '-' }}</span>
                                                                        </div>
                                                                        <div class="ivr-order-payment-info__field">
                                                                            <span class="ivr-order-payment-info__label">Bank Ref No.</span>
                                                                            <span class="ivr-order-payment-info__value">{{ $recentPayment?->bankReferenceNumber() ?: '-' }}</span>
                                                                        </div>
                                                                        <div class="ivr-order-payment-info__field">
                                                                            <span class="ivr-order-payment-info__label">Payment Status</span>
                                                                            <span class="ivr-order-payment-info__value">{{ $recentPayment ? str($recentPaymentStatus)->replace('_', ' ')->title() : ($recentPaymentLink?->statusLabel() ?? '-') }}</span>
                                                                        </div>
                                                                        <div class="ivr-order-payment-info__field">
                                                                            <span class="ivr-order-payment-info__label">Amount</span>
                                                                            <span class="ivr-order-payment-info__value">
                                                                                {{ $recentPayment ? ($recentPayment->currency ?: 'INR').' '.number_format((float) $recentPayment->amount, 2) : ($recentPaymentLink ? 'Rs. '.number_format((float) $recentPaymentLink->amount, 2) : '-') }}
                                                                            </span>
                                                                        </div>
                                                                        <div class="ivr-order-payment-info__field">
                                                                            <span class="ivr-order-payment-info__label">Paid Amount</span>
                                                                            <span class="ivr-order-payment-info__value">Rs. {{ number_format($recentPaidAmount, 2) }}</span>
                                                                        </div>
                                                                        <div class="ivr-order-payment-info__field">
                                                                            <span class="ivr-order-payment-info__label">Balance COD Amount</span>
                                                                            <span class="ivr-order-payment-info__value">Rs. {{ number_format($recentBalanceAmount, 2) }}</span>
                                                                        </div>
                                                                        <div class="ivr-order-payment-info__field">
                                                                            <span class="ivr-order-payment-info__label">Expires</span>
                                                                            <span class="ivr-order-payment-info__value">{{ $recentPaymentLink?->expires_at?->format('d M Y, h:i A') ?? '-' }}</span>
                                                                        </div>
                                                                        <div class="ivr-order-payment-info__field">
                                                                            <span class="ivr-order-payment-info__label">Paid At</span>
                                                                            <span class="ivr-order-payment-info__value">{{ $recentPayment?->paid_at?->format('d M Y, h:i A') ?? $recentPaymentLink?->paid_at?->format('d M Y, h:i A') ?? '-' }}</span>
                                                                        </div>
                                                                    </div>
                                                                    </div>
                                                                </div>
                                                            @endif
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                    </div>
                                                    @if ($recentOrders->count() > 1)
                                                        <div class="ivr-recent-orders-carousel__controls">
                                                            <button class="btn btn-sm btn-outline-success" type="button" data-bs-target="#recentOrdersCarousel{{ $call->id }}" data-bs-slide="prev">
                                                                <i class="ti ti-chevron-left"></i>
                                                            </button>
                                                            <span class="ivr-recent-orders-carousel__count">{{ $recentOrders->count() }} orders</span>
                                                            <button class="btn btn-sm btn-outline-success" type="button" data-bs-target="#recentOrdersCarousel{{ $call->id }}" data-bs-slide="next">
                                                                <i class="ti ti-chevron-right"></i>
                                                            </button>
                                                        </div>
                                                    @endif
                                                </div>
                                                <div class="d-flex justify-content-end mt-2">
                                                    <a href="{{ $customer?->id ? route('orders', ['customer_id' => $customer->id]) : route('orders', ['search' => $call->customer_number]) }}" class="btn btn-sm btn-outline-success">Open orders page</a>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="card border-0 shadow-sm h-100 ivr-detail-card">
                                    <div class="card-header bg-white border-bottom-0 d-flex align-items-center justify-content-between">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="ivr-detail-card-icon ivr-detail-card-icon--address"><i class="ti ti-map-pin"></i></span>
                                            <div>
                                                <h6 class="mb-1">Addresses</h6>
                                                <small class="text-muted">Customer shipping & billing addresses</small>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-secondary">{{ $customerAddresses->count() }}</span>
                                            <button class="btn btn-sm btn-outline-success ivr-collapse-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#addressesCollapse{{ $call->id }}" aria-expanded="false" aria-controls="addressesCollapse{{ $call->id }}">
                                                <i class="ti ti-chevron-down"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="ivr-quickfacts">
                                        @if ($customerAddresses->isNotEmpty())
                                            <span class="chip"><i class="ti ti-map-pin"></i>{{ $customerAddresses->first()->city ?: '-' }}, {{ $customerAddresses->first()->state ?: '-' }}</span>
                                            <span class="chip"><i class="ti ti-list"></i>{{ $customerAddresses->count() }} saved</span>
                                        @else
                                            <span class="chip chip-muted">No saved address</span>
                                        @endif
                                    </div>
                                    <div class="collapse" id="addressesCollapse{{ $call->id }}">
                                        <div class="card-body">
                                            @if($customerAddresses->isEmpty())
                                                <div class="text-muted">No saved addresses for this customer.</div>
                                            @else
                                                <div id="addressesCarousel{{ $call->id }}" class="carousel slide ivr-address-carousel" data-bs-ride="false" data-bs-interval="false">
                                                    <div class="carousel-inner">
                                                        @foreach($customerAddresses as $address)
                                                            <div class="carousel-item {{ $loop->first ? 'active' : '' }}">
                                                                <div class="ivr-address-slide">
                                                                    <div class="ivr-address-slide__head">
                                                                        <span class="ivr-address-slide__label">{{ ucfirst($address->label ?: 'Address') }}</span>
                                                                        <span class="badge bg-light text-success border">{{ $loop->iteration }} / {{ $customerAddresses->count() }}</span>
                                                                    </div>
                                                                    <div class="ivr-address-slide__body">
                                                                        {{ $address->address1 }}{{ $address->address2 ? ', '.$address->address2 : '' }}
                                                                    </div>
                                                                    <div class="ivr-address-slide__meta">
                                                                        <i class="ti ti-map-pin"></i>
                                                                        <span>{{ $address->city ?: '-' }}, {{ $address->state ?: '-' }} {{ $address->pincode ?: '' }}</span>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                    @if($customerAddresses->count() > 1)
                                                        <div class="ivr-address-carousel__controls">
                                                            <button class="btn btn-sm btn-outline-success" type="button" data-bs-target="#addressesCarousel{{ $call->id }}" data-bs-slide="prev">
                                                                <i class="ti ti-chevron-left"></i>
                                                            </button>
                                                            <span class="ivr-address-carousel__count">{{ $customerAddresses->count() }} addresses</span>
                                                            <button class="btn btn-sm btn-outline-success" type="button" data-bs-target="#addressesCarousel{{ $call->id }}" data-bs-slide="next">
                                                                <i class="ti ti-chevron-right"></i>
                                                            </button>
                                                        </div>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if ($order)
                            <div class="card border-0 shadow-sm mt-3 ivr-detail-card">
                                <div class="card-header bg-white border-bottom-0 d-flex align-items-center justify-content-between">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="ivr-detail-card-icon ivr-detail-card-icon--products"><i class="ti ti-package"></i></span>
                                        <div>
                                            <h6 class="mb-1">Order Products</h6>
                                            <small class="text-muted">All line items for this order</small>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                                        @if ($productSourceOrders->count() > 1)
                                            <select class="form-select form-select-sm ivr-order-products-select" data-call-id="{{ $call->id }}" aria-label="Select order to view products">
                                                @foreach ($productSourceOrders as $productOrder)
                                                    <option value="{{ $productOrder->id }}" @selected((int) $productOrder->id === (int) $order->id)>
                                                        {{ $productOrder->order_number }} / Rs. {{ number_format((float) $productOrder->grand_total, 2) }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        @endif
                                        <span class="badge bg-light text-success border ivr-order-products-count" data-call-id="{{ $call->id }}">{{ $orderItemCount }} item{{ $orderItemCount === 1 ? '' : 's' }}</span>
                                        <button class="btn btn-sm btn-outline-success ivr-collapse-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#orderProductsCollapse{{ $call->id }}" aria-expanded="false" aria-controls="orderProductsCollapse{{ $call->id }}">
                                            <i class="ti ti-chevron-down"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="collapse" id="orderProductsCollapse{{ $call->id }}">
                                    <div class="card-body">
                                        <script type="application/json" class="ivr-order-products-data" data-call-id="{{ $call->id }}">@json($productDetailsByOrderId)</script>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered mb-0 ivr-products-table">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Item</th>
                                                        <th>SKU</th>
                                                        <th class="text-center">Qty</th>
                                                        <th class="text-end">Unit</th>
                                                        <th class="text-end">Discount</th>
                                                        <th class="text-end">GST</th>
                                                        <th class="text-end">Tax</th>
                                                        <th class="text-end">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="ivr-order-products-tbody" data-call-id="{{ $call->id }}">
                                                    @forelse ($orderItems as $item)
                                                        @php
                                                            $displayPrice = app(\App\Services\OrderItemPriceDisplayService::class)->forItem($item, $order);
                                                        @endphp
                                                        <tr>
                                                            <td>{{ $item->name }}</td>
                                                            <td>{{ $item->sku ?: '-' }}</td>
                                                            <td class="text-center">{{ $item->quantity }}</td>
                                                            <td class="text-end">Rs. {{ number_format($displayPrice['unit_price'], 2) }}</td>
                                                            <td class="text-end">Rs. {{ number_format($displayPrice['discount_total'], 2) }}</td>
                                                            <td class="text-end">
                                                                @if ($displayPrice['gst_rate'] !== null)
                                                                    {{ number_format($displayPrice['gst_rate'], 2) }}% {{ $displayPrice['tax_included'] ? 'Incl' : 'Excl' }}
                                                                @else
                                                                    -
                                                                @endif
                                                            </td>
                                                            <td class="text-end">Rs. {{ number_format($displayPrice['tax_total'], 2) }}</td>
                                                            <td class="text-end">Rs. {{ number_format($displayPrice['total'], 2) }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="8" class="text-center text-muted py-3">No products added to this order.</td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card">
                    <div class="card-body text-center text-muted py-5">No IVR calls received yet.</div>
                </div>
            </div>
        @endforelse
    </div>

    <div class="mt-3">
        {{ $calls->links() }}
    </div>
@endsection

@section('modals')
    @php
        $ivrProductCatalog = $productCatalog ?? [];
        $ivrCustomerOptions = $customerOptions ?? [];
    @endphp

    <div class="modal fade manual-call-modal" id="manualIvrCallModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title mb-1">Create Manual Call</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="{{ route('ivr.manual-calls.store') }}" id="manualIvrCallForm">
                    @csrf
                    <div class="modal-body bg-light">
                        @if ($errors->any())
                            <div class="alert alert-danger py-2">
                                <strong>Unable to create manual call.</strong> Please check the highlighted fields.
                            </div>
                        @endif

                        <div class="manual-call-section mb-3">
                            <div class="manual-call-section-title">Customer</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Existing Customer</label>
                                    <select name="customer_id" id="manualCallCustomerId" class="form-select">
                                        <option value="">New customer / enter phone manually</option>
                                        @foreach ($ivrCustomerOptions as $customerOption)
                                            <option
                                                value="{{ $customerOption['id'] }}"
                                                data-name="{{ $customerOption['name'] }}"
                                                data-email="{{ $customerOption['email'] }}"
                                                data-phone="{{ $customerOption['phone'] }}"
                                                @selected((string) old('customer_id') === (string) $customerOption['id'])
                                            >
                                                {{ $customerOption['name'] }} / {{ $customerOption['phone'] ?: $customerOption['email'] ?: 'No contact' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Phone Number <span class="text-danger">*</span></label>
                                    <input type="text" name="customer_phone" id="manualCallPhone" class="form-control @error('customer_phone') is-invalid @enderror" value="{{ old('customer_phone') }}" placeholder="+91XXXXXXXXXX">
                                    @error('customer_phone')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Customer Name</label>
                                    <input type="text" name="customer_name" id="manualCallName" class="form-control" value="{{ old('customer_name') }}" placeholder="Customer name">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Email</label>
                                    <input type="email" name="customer_email" id="manualCallEmail" class="form-control @error('customer_email') is-invalid @enderror" value="{{ old('customer_email') }}" placeholder="customer@example.com">
                                    @error('customer_email')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="manual-call-section">
                            <div class="manual-call-section-title">Assignment</div>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label">Assign To</label>
                                    <select name="assigned_to" class="form-select">
                                        <option value="">Me</option>
                                        @foreach ($users as $user)
                                            <option value="{{ $user->id }}" @selected((string) old('assigned_to') === (string) $user->id)>{{ $user->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="ti ti-phone-plus me-1"></i>Create Manual Call
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if (user_can(['ivr.agents.manage', 'users.permissions']))
    <div class="modal fade" id="ivrAgentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">IVR Executives</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="ivrAgentForm" method="POST" action="{{ route('ivr.agents.store') }}">
                    @csrf
                    <div class="modal-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label">User</label>
                                <select id="ivrAgentUser" name="user_id" class="form-select" required>
                                    @foreach ($users as $user)
                                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Executive Number</label>
                                <input id="ivrAgentExecutiveNumber" type="text" name="executive_number" class="form-control" placeholder="+91...">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Priority</label>
                                <input id="ivrAgentPriority" type="number" name="priority" class="form-control" value="100" min="1" max="999" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Max Open</label>
                                <input id="ivrAgentMaxOpen" type="number" name="max_open_calls" class="form-control" value="1000" min="1" max="1000" required>
                            </div>
                            <div class="col-md-1 d-flex align-items-end">
                                <div class="form-check">
                                    <input id="ivrAgentIsAvailable" class="form-check-input" type="checkbox" name="is_available" value="1" checked>
                                    <label class="form-check-label">On</label>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Executive</th>
                                        <th>Number</th>
                                        <th>Priority</th>
                                        <th>Max Open</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($agents as $agent)
                                        <tr class="ivr-agent-row" data-user-id="{{ $agent->user_id }}">
                                            <td>{{ $agent->user?->name }}</td>
                                            <td>{{ $agent->executive_number ?: '-' }}</td>
                                            <td>{{ $agent->priority }}</td>
                                            <td>{{ $agent->max_open_calls }}</td>
                                            <td><span class="badge bg-{{ $agent->is_available ? 'success' : 'secondary' }}">{{ $agent->is_available ? 'Available' : 'Offline' }}</span></td>
                                            <td>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-primary ivr-agent-edit-btn"
                                                    data-user-id="{{ $agent->user_id }}"
                                                    data-executive-number="{{ e($agent->executive_number ?? '') }}"
                                                    data-priority="{{ $agent->priority }}"
                                                    data-max-open="{{ $agent->max_open_calls }}"
                                                    data-available="{{ $agent->is_available ? 1 : 0 }}"
                                                >Edit</button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center text-muted">No IVR executives configured.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Executive</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
        (function () {
            const agentModal = document.getElementById('ivrAgentModal');
            const agentForm = document.getElementById('ivrAgentForm');

            if (!agentModal || !agentForm) {
                return;
            }

            const userSelect = document.getElementById('ivrAgentUser');
            const executiveInput = document.getElementById('ivrAgentExecutiveNumber');
            const priorityInput = document.getElementById('ivrAgentPriority');
            const maxOpenInput = document.getElementById('ivrAgentMaxOpen');
            const availableInput = document.getElementById('ivrAgentIsAvailable');
            const submitButton = agentForm.querySelector('button[type="submit"]');

            function resetAgentForm() {
                agentForm.reset();

                if (priorityInput) {
                    priorityInput.value = 100;
                }
                if (maxOpenInput) {
                    maxOpenInput.value = 10;
                }
                if (availableInput) {
                    availableInput.checked = true;
                }
                agentModal.querySelectorAll('.ivr-agent-row.is-editing').forEach((row) => row.classList.remove('is-editing'));

                if (submitButton) {
                    submitButton.textContent = 'Save Executive';
                }
            }

            agentModal.addEventListener('click', function (event) {
                const button = event.target.closest('.ivr-agent-edit-btn');

                if (!button) {
                    return;
                }

                const row = button.closest('.ivr-agent-row');
                const userId = button.dataset.userId || row?.dataset.userId || '';

                agentModal.querySelectorAll('.ivr-agent-row.is-editing').forEach((item) => item.classList.remove('is-editing'));
                row?.classList.add('is-editing');

                if (userSelect) {
                    userSelect.value = userId;
                    userSelect.dispatchEvent(new Event('change', { bubbles: true }));
                }
                if (executiveInput) {
                    executiveInput.value = button.dataset.executiveNumber || '';
                    executiveInput.focus();
                    executiveInput.select();
                }
                if (priorityInput) {
                    priorityInput.value = button.dataset.priority || '100';
                }
                if (maxOpenInput) {
                    maxOpenInput.value = button.dataset.maxOpen || '10';
                }
                if (availableInput) {
                    availableInput.checked = button.dataset.available === '1';
                }
                if (submitButton) {
                    submitButton.textContent = 'Update Executive';
                }
            });

            agentModal.addEventListener('hidden.bs.modal', resetAgentForm);
        })();
    </script>
    @endif

    <div class="modal fade" id="ivrCancelFollowupModal" tabindex="-1" aria-labelledby="ivrCancelFollowupModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-0 pb-0">
                    <div>
                        <h5 class="modal-title" id="ivrCancelFollowupModalTitle">Cancel Follow-up</h5>
                        <p class="text-muted mb-0 small">This will remove the scheduled follow-up from the queue.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex align-items-start gap-3">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-danger-transparent text-danger flex-shrink-0" style="width: 44px; height: 44px;">
                            <i class="ti ti-calendar-x fs-4"></i>
                        </span>
                        <div>
                            <div class="fw-semibold mb-1">Are you sure?</div>
                            <div class="text-muted" id="ivrCancelFollowupModalMessage">
                                Cancel this follow-up?
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep Follow-up</button>
                    <button type="button" class="btn btn-danger" id="ivrConfirmCancelFollowupBtn">
                        <i class="ti ti-circle-x me-1"></i>Cancel Follow-up
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="ivrUpdateFollowupModal" tabindex="-1" aria-labelledby="ivrUpdateFollowupModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST" id="ivrUpdateFollowupForm">
                    @csrf
                    <input type="hidden" name="action" value="follow_up">
                    <input type="hidden" name="lead_type" value="inquiry">
                    <input type="hidden" name="followup_action_id" id="ivrUpdateFollowupId" value="">
                    <div class="modal-header border-0 pb-0">
                        <div>
                            <h5 class="modal-title" id="ivrUpdateFollowupModalTitle">Update Follow-up</h5>
                            <p class="text-muted mb-0 small" id="ivrUpdateFollowupSubtitle">Change the callback date and remarks.</p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Follow-up Date</label>
                                <input type="datetime-local" name="followup_at" id="ivrUpdateFollowupAt" class="form-control" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Remarks</label>
                                <textarea name="remarks" id="ivrUpdateFollowupRemarks" class="form-control" rows="4" required placeholder="What should the executive follow up on?"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-gradient-success">
                            <i class="ti ti-circle-check me-1"></i>Update Follow-up
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @foreach ($calls as $call)
        @php
            $canCreateOrderOutcome = user_can('orders.verify');
            $canFollowUpOutcome = user_can('leads.followups.manage');
            $canCancelOutcome = user_can('leads.cancel');
            $customer = $call->customer;
            $order = $call->order;
            $modalPaymentStatusValue = $order?->payment_status instanceof \BackedEnum
                ? $order->payment_status->value
                : (string) ($order?->payment_status ?? 'pending');
            $addressLocked = in_array($modalPaymentStatusValue, ['paid', 'authorized'], true);
            $address = $order?->shippingAddress ?: $customer?->addresses?->first();
            $firstItem = $order?->items?->first();
            $modalCustomerOrders = $customer?->orders?->sortByDesc(fn ($o) => $o->ordered_at)->values() ?? collect();
            $fallbackAction = $canCreateOrderOutcome && $firstItem ? 'pay_now' : ($canFollowUpOutcome ? 'follow_up' : ($canCancelOutcome ? 'cancel' : ''));
            $allowedModalActions = array_values(array_filter([
                $canCreateOrderOutcome ? 'pay_now' : null,
                $canCreateOrderOutcome ? 'partial_payment' : null,
                $canCreateOrderOutcome ? 'pay_later' : null,
                $canFollowUpOutcome ? 'follow_up' : null,
                $canCancelOutcome ? 'cancel' : null,
            ]));
            $lastActionForOrder = function ($o) use ($allowedModalActions): ?string {
                $savedAction = $o?->actions
                    ?->whereIn('action', $allowedModalActions)
                    ->sortByDesc(fn ($action) => $action->created_at)
                    ->first()
                    ?->action;

                return is_string($savedAction) && in_array($savedAction, $allowedModalActions, true) ? $savedAction : null;
            };
            $itemsForOrder = fn ($o) => $o?->items?->map(fn ($item) => [
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'quantity' => $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount' => (float) data_get($item->raw_payload, 'discount_percent', 0),
                'sku' => $item->sku,
            ])->values()->all() ?: [];
            $orderItemsByOrderId = $modalCustomerOrders->mapWithKeys(fn ($o) => [(string) $o->id => $itemsForOrder($o)])->all();
            $orderItemsByOrderId['new'] = [];
            $defaultOrderId = $order?->id ?? $modalCustomerOrders->first()?->id;
            $actionByOrderId = $modalCustomerOrders->mapWithKeys(fn ($o) => [(string) $o->id => $lastActionForOrder($o) ?? ($o->items?->isNotEmpty() && $canCreateOrderOutcome ? 'pay_now' : $fallbackAction)])->all();
            $actionByOrderId['new'] = $fallbackAction ?: ($canCreateOrderOutcome ? 'pay_now' : '');
            $defaultAction = (string) ($defaultOrderId ? ($actionByOrderId[(string) $defaultOrderId] ?? $fallbackAction) : $fallbackAction);
            $modalCustomerInitials = $customer?->name
                ? collect(preg_split('/\s+/', trim($customer->name)))->filter()->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->take(2)->implode('')
                : '?';
            $modalPhone = $customer?->phone ?: $call->customer_number;
        @endphp
        @continue($defaultAction === '')
        <div class="modal fade call-action-modal" id="callActionModal{{ $call->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-xl">
                <div class="modal-content">
                    <form method="POST" action="{{ route('ivr.calls.actions.store', $call) }}">
                        @csrf
                        <input type="hidden" name="followup_action_id" class="ivr-followup-action-id" value="">
                        <div class="modal-header ivr-modal-header">
                            <div class="d-flex align-items-center gap-3">
                                <span class="ivr-avatar">{{ $modalCustomerInitials }}</span>
                                <div>
                                    <h5 class="modal-title mb-1">{{ $customer?->name ?? 'New Customer' }}</h5>
                                    <div class="d-flex flex-wrap gap-2 ivr-modal-subtitle">
                                        <span class="ivr-modal-meta-chip"><i class="ti ti-phone fs-14"></i>{{ $modalPhone ?: 'Unknown Number' }}</span>
                                        @if ($order)
                                            <span class="ivr-modal-meta-chip"><i class="ti ti-receipt fs-14"></i>{{ $order->order_number }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body bg-light">
                            <div class="ivr-form-section ivr-form-section--lead">
                                <div class="ivr-section-title">
                                    <h6 class="ivr-step-title"><span>1</span><i class="ti ti-clipboard-list ivr-step-icon"></i>Lead Details</h6>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label">Lead Type</label>
                                        <select name="lead_type" class="form-select ivr-lead-type-select" required>
                                            <option value="inquiry">General inquiry</option>
                                            <option value="product_buying" @selected((bool) $firstItem)>Product buying</option>
                                        </select>
                                    </div>
                                    <div class="col-md-9 ivr-query-field">
                                        <label class="form-label">Requirement</label>
                                        <input type="text" name="product_name" class="form-control ivr-product-name-input" value="{{ $firstItem?->name }}" placeholder="Customer requirement or product query">
                                    </div>
                                </div>
                            </div>

                            <div class="ivr-form-section ivr-form-section--customer">
                                <div class="ivr-section-title">
                                    <h6 class="ivr-step-title"><span>2</span><i class="ti ti-user ivr-step-icon"></i>Customer</h6>
                                </div>
                                <input type="hidden" name="customer_id" class="ivr-customer-id" value="{{ $customer?->id }}">
                                <div class="row g-3">
                                    <div class="col-md-12">
                                        <label class="form-label">Customer</label>
                                        <select class="form-select ivr-customer-select" data-placeholder="Search existing customer or type a new name / phone / email">
                                            <option value=""></option>
                                            @foreach ($ivrCustomerOptions as $option)
                                                <option value="{{ $option['id'] }}" @selected($customer?->id === $option['id'])>
                                                    {{ trim(($option['name'] ?: 'Customer').' | '.($option['phone'] ?: '-').' | '.($option['email'] ?: '-')) }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Customer Name</label>
                                        <input type="text" name="customer_name" class="form-control ivr-customer-name" value="{{ $customer?->name }}" data-shipment-required="1">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">WhatsApp / Phone</label>
                                        <input type="text" name="customer_phone" class="form-control ivr-customer-phone" value="{{ $customer?->phone ?: $call->customer_number }}" data-shipment-required="1" inputmode="tel">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Alternate Number</label>
                                        <input type="text" name="customer_alternate_phone" class="form-control ivr-customer-alternate-phone" value="{{ $customer?->alternate_phone }}" inputmode="tel">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Email</label>
                                        <input type="email" name="customer_email" class="form-control ivr-customer-email" value="{{ $customer?->email }}">
                                    </div>
                                </div>
                            </div>

                            @if ($modalCustomerOrders->isNotEmpty())
                                <div class="ivr-form-section ivr-form-section--order">
                                    <div class="ivr-section-title">
                                        <h6 class="ivr-step-title"><span>3</span><i class="ti ti-arrows-shuffle ivr-step-icon"></i>Order Choice</h6>
                                    </div>
                                    <div class="ivr-action-grid">
                                        @foreach ($modalCustomerOrders as $customerOrder)
                                            <label class="ivr-action-card">
                                                <input type="radio" name="order_mode" class="form-check-input ivr-order-mode-radio" value="existing" data-order-id="{{ $customerOrder->id }}" @checked($defaultOrderId === $customerOrder->id)>
                                                <span class="ivr-action-card-icon"><i class="ti ti-refresh"></i></span>
                                                <span>
                                                    <strong>Continue {{ $customerOrder->order_number }}</strong>
                                                    <small>Rs. {{ number_format((float) $customerOrder->grand_total, 2) }} &middot; {{ $customerOrder->ordered_at?->format('d M Y') }}</small>
                                                </span>
                                            </label>
                                        @endforeach
                                        <label class="ivr-action-card">
                                            <input type="radio" name="order_mode" class="form-check-input ivr-order-mode-radio" value="new">
                                            <span class="ivr-action-card-icon"><i class="ti ti-plus"></i></span>
                                            <span>
                                                <strong>Create New Order</strong>
                                                <small>Keep the customer details, but start with fresh products.</small>
                                            </span>
                                        </label>
                                    </div>
                                    <input type="hidden" name="order_id" class="ivr-order-id-input" value="{{ $defaultOrderId }}">
                                </div>
                            @else
                                <input type="hidden" name="order_mode" value="new">
                            @endif

                            <div class="ivr-form-section ivr-form-section--products ivr-product-panel d-none">
                                <div class="ivr-section-title">
                                    <h6 class="ivr-step-title"><span>{{ $modalCustomerOrders->isNotEmpty() ? 4 : 3 }}</span><i class="ti ti-shopping-cart ivr-step-icon"></i>Products To Buy</h6>
                                    <button type="button" class="btn btn-sm btn-outline-primary ivr-add-product">
                                        <i class="ti ti-plus me-1"></i>Add Product
                                    </button>
                                </div>
                                <div class="ivr-product-rows" data-next-index="0">
                                    <script type="application/json" class="ivr-initial-items" data-default-order-id="{{ $defaultOrderId }}">@json($orderItemsByOrderId)</script>
                                    <script type="application/json" class="ivr-initial-actions">@json($actionByOrderId)</script>
                                </div>
                                <div class="ivr-order-summary-strip">
                                    <span class="chip"><i class="ti ti-sum"></i>Subtotal Rs. <span class="ivr-order-subtotal">0.00</span></span>
                                    <span class="chip"><i class="ti ti-discount-2"></i>Discount Rs. <span class="ivr-order-discount">0.00</span></span>
                                    <span class="chip"><i class="ti ti-receipt-tax"></i>Tax Rs. <span class="ivr-order-tax">0.00</span></span>
                                    <span class="ivr-grand-total">Rs. <span class="ivr-order-total">0.00</span></span>
                                </div>
                            </div>

                            <div class="ivr-form-section ivr-form-section--address">
                                <div class="ivr-section-title">
                                    <h6 class="ivr-step-title"><span>{{ $order ? 5 : 4 }}</span><i class="ti ti-map-pin ivr-step-icon"></i>Delivery Address</h6>
                                    @if ($addressLocked)
                                        <span class="badge bg-success-transparent text-success">Locked after payment</span>
                                    @endif
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label">Address</label>
                                        <input type="text" name="address1" class="form-control ivr-address1" value="{{ $address?->address1 }}" data-shipment-required="1" data-address-field="1" @readonly($addressLocked)>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Address 2</label>
                                        <input type="text" name="address2" class="form-control ivr-address2" value="{{ $address?->address2 }}" data-address-field="1" @readonly($addressLocked)>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">City</label>
                                        <input type="text" name="city" class="form-control ivr-city" value="{{ $address?->city }}" data-shipment-required="1" data-address-field="1" @readonly($addressLocked)>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">State</label>
                                        <input type="text" name="state" class="form-control ivr-state" value="{{ $address?->state }}" data-shipment-required="1" data-address-field="1" @readonly($addressLocked)>
                                    </div>
                                    <div class="col-md-1">
                                        <label class="form-label">PIN</label>
                                        <input type="text" name="pincode" class="form-control ivr-pincode" value="{{ $address?->pincode }}" data-shipment-required="1" data-address-field="1" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" @readonly($addressLocked)>
                                    </div>
                                </div>
                            </div>

                            <div class="ivr-form-section ivr-form-section--outcome">
                                <div class="ivr-section-title">
                                    <h6 class="ivr-step-title"><span>{{ $order ? 6 : 5 }}</span><i class="ti ti-phone-outgoing ivr-step-icon"></i>Call Outcome</h6>
                                </div>
                                <div class="row g-3">
                                    <div class="col-12">
                                        <input type="hidden" name="action" class="ivr-action-select" value="{{ $defaultAction }}">
                                        <div class="ivr-action-grid">
                                            @if ($canCreateOrderOutcome)
                                            <label class="ivr-action-card ivr-product-action">
                                                <input type="radio" class="form-check-input ivr-action-radio" value="pay_now" @checked($defaultAction === 'pay_now')>
                                                <span class="ivr-action-card-icon"><i class="ti ti-credit-card"></i></span>
                                                <span>
                                                    <strong>Create Order & Pay Now</strong>
                                                    <small>Confirm products and send the full payment link.</small>
                                                </span>
                                            </label>
                                            <label class="ivr-action-card ivr-product-action">
                                                <input type="radio" class="form-check-input ivr-action-radio" value="pay_later">
                                                <span class="ivr-action-card-icon"><i class="ti ti-truck-delivery"></i></span>
                                                <span>
                                                    <strong>Create Order & Pay Later</strong>
                                                    <small>Confirm products and keep payment pending as COD.</small>
                                                </span>
                                            </label>
                                            <label class="ivr-action-card ivr-product-action">
                                                <input type="radio" class="form-check-input ivr-action-radio" value="partial_payment">
                                                <span class="ivr-action-card-icon"><i class="ti ti-split"></i></span>
                                                <span>
                                                    <strong>Create Order & Pay Partial</strong>
                                                    <small>Confirm products and collect a partial payment now.</small>
                                                </span>
                                            </label>
                                            @endif
                                            @if ($canFollowUpOutcome)
                                            <label class="ivr-action-card">
                                                <input type="radio" class="form-check-input ivr-action-radio" value="follow_up" @checked($defaultAction === 'follow_up')>
                                                <span class="ivr-action-card-icon"><i class="ti ti-calendar-time"></i></span>
                                                <span>
                                                    <strong>Follow Up With Reminder</strong>
                                                    <small>Schedule the next call without placing an order.</small>
                                                </span>
                                            </label>
                                            @endif
                                            @if ($canCancelOutcome)
                                            <label class="ivr-action-card">
                                                <input type="radio" class="form-check-input ivr-action-radio" value="cancel" @checked($defaultAction === 'cancel')>
                                                <span class="ivr-action-card-icon"><i class="ti ti-circle-x"></i></span>
                                                <span>
                                                    <strong>Cancel With Remarks</strong>
                                                    <small>Record the cancellation reason against this call/order.</small>
                                                </span>
                                            </label>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col-md-4 ivr-followup-panel">
                                        <label class="form-label">Follow-up Date</label>
                                        <input type="datetime-local" name="followup_at" class="form-control ivr-followup-at-input">
                                    </div>
                                    <div class="col-md-4 ivr-payment-panel d-none">
                                        <label class="form-label ivr-amount-label">Payment Link Amount</label>
                                        <input type="number" name="amount" class="form-control ivr-amount-input" value="{{ $order?->grand_total ?? 0 }}" min="1" step="0.01" @disabled(! in_array($defaultAction, ['pay_now', 'partial_payment'], true))>
                                        <div class="form-text ivr-partial-minimum-help d-none"></div>
                                    </div>
                                    <div class="col-md-8">
                                        <label class="form-label">Remarks</label>
                                        <textarea name="remarks" class="form-control ivr-remarks-input" rows="3" required placeholder="Mandatory remarks for call outcome, customer query, payment commitment or cancellation reason.">{{ $call->remarks }}</textarea>
                                    </div>
                                </div>
                                <div class="ivr-action-panel mt-3">
                                    <div class="small ivr-action-help"></div>
                                    <div class="small mt-2 ivr-send-link-feedback d-none"></div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-outline-success ivr-send-link-btn me-2 d-none">
                                <i class="ti ti-send me-1"></i>Send Link
                            </button>
                            <button type="submit" class="btn btn-gradient-success ivr-save-outcome-btn">
                                <i class="ti ti-circle-check me-1"></i>Save Call Outcome
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach

    @php
        $ivrCommercialRules = [
            'partialMinimumBelow4000Percent' => (float) app(\App\Services\IntegrationSettingsService::class)->value('order_commercials', 'partial_payment_minimum_below_4000_percent', '0'),
            'partialMinimumAbove4000Percent' => (float) app(\App\Services\IntegrationSettingsService::class)->value('order_commercials', 'partial_payment_minimum_above_4000_percent', '0'),
            'partialFullPaymentThreshold' => \App\Services\OrderCommercialRulesService::PARTIAL_PAYMENT_FULL_PAYMENT_THRESHOLD,
            'discountBelow4000Percent' => (float) app(\App\Services\IntegrationSettingsService::class)->value('order_commercials', 'discount_below_4000_percent', '0'),
            'discountAbove4000Percent' => (float) app(\App\Services\IntegrationSettingsService::class)->value('order_commercials', 'discount_above_4000_percent', '0'),
        ];
    @endphp

    <script>
        window.ivrProductCatalog = @json($ivrProductCatalog);
        window.ivrCustomerOptions = @json($ivrCustomerOptions);
        window.ivrCommercialRules = @json($ivrCommercialRules);

        document.addEventListener('DOMContentLoaded', function () {
            const catalog = window.ivrProductCatalog || [];
            const customers = window.ivrCustomerOptions || [];
            const commercialRules = window.ivrCommercialRules || {};
            const manualCallForm = document.getElementById('manualIvrCallForm');

            if (manualCallForm) {
                const customerSelect = manualCallForm.querySelector('#manualCallCustomerId');
                const phoneInput = manualCallForm.querySelector('#manualCallPhone');
                const nameInput = manualCallForm.querySelector('#manualCallName');
                const emailInput = manualCallForm.querySelector('#manualCallEmail');

                customerSelect?.addEventListener('change', function () {
                    const selected = customerSelect.selectedOptions[0];

                    if (!selected || !selected.value) {
                        return;
                    }

                    if (nameInput) nameInput.value = selected.dataset.name || '';
                    if (emailInput) emailInput.value = selected.dataset.email || '';
                    if (phoneInput) phoneInput.value = selected.dataset.phone || '';
                });

                @if ($errors->any())
                    const manualCallModal = document.getElementById('manualIvrCallModal');
                    if (manualCallModal && window.bootstrap) {
                        bootstrap.Modal.getOrCreateInstance(manualCallModal).show();
                    }
                @endif
            }

            jQuery('.collapse[id^="callProducts"]').on('show.bs.collapse hide.bs.collapse', function (event) {
                const isOpening = event.type === 'show';
                const $toggle = jQuery('[data-bs-target="#' + this.id + '"]');

                $toggle.attr('aria-expanded', isOpening ? 'true' : 'false');
                $toggle.find('.ivr-products-toggle-text').text(isOpening ? 'Hide products' : 'View products');
            });

            // Rotate chevrons and update aria-expanded for all collapsible panels created for call details
            jQuery('.collapse[id*="Collapse"]').on('show.bs.collapse hide.bs.collapse', function (event) {
                const isOpening = event.type === 'show';
                const $btn = jQuery('[data-bs-target="#' + this.id + '"]');

                $btn.attr('aria-expanded', isOpening ? 'true' : 'false');
                $btn.find('i.ti-chevron-down').toggleClass('ivr-rotated', isOpening);
            });

            function escapeProductHtml(value) {
                return String(value ?? '').replace(/[&<>"']/g, (char) => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;',
                }[char]));
            }

            function formatProductMoney(value) {
                return Number.parseFloat(value || 0).toLocaleString('en-IN', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                });
            }

            function renderOrderProducts(callId, orderId) {
                const dataScript = document.querySelector('.ivr-order-products-data[data-call-id="' + callId + '"]');
                const tbody = document.querySelector('.ivr-order-products-tbody[data-call-id="' + callId + '"]');
                const countBadge = document.querySelector('.ivr-order-products-count[data-call-id="' + callId + '"]');

                if (!dataScript || !tbody) {
                    return;
                }

                const orders = JSON.parse(dataScript.textContent || '{}');
                const selected = orders[String(orderId)] || { item_count: 0, items: [] };
                const items = Array.isArray(selected.items) ? selected.items : [];

                if (countBadge) {
                    countBadge.textContent = selected.item_count + ' item' + (selected.item_count === 1 ? '' : 's');
                }

                if (items.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-3">No products added to this order.</td></tr>';
                    return;
                }

                tbody.innerHTML = items.map((item) => {
                    const gst = item.gst_rate === null || item.gst_rate === undefined
                        ? '-'
                        : formatProductMoney(item.gst_rate) + '% ' + (item.tax_included ? 'Incl' : 'Excl');

                    return '<tr>' +
                        '<td>' + escapeProductHtml(item.name) + '</td>' +
                        '<td>' + escapeProductHtml(item.sku || '-') + '</td>' +
                        '<td class="text-center">' + escapeProductHtml(item.quantity || 0) + '</td>' +
                        '<td class="text-end">Rs. ' + formatProductMoney(item.unit) + '</td>' +
                        '<td class="text-end">Rs. ' + formatProductMoney(item.discount) + '</td>' +
                        '<td class="text-end">' + escapeProductHtml(gst) + '</td>' +
                        '<td class="text-end">Rs. ' + formatProductMoney(item.tax) + '</td>' +
                        '<td class="text-end">Rs. ' + formatProductMoney(item.total) + '</td>' +
                    '</tr>';
                }).join('');
            }

            document.querySelectorAll('.ivr-order-products-select').forEach((select) => {
                renderOrderProducts(select.dataset.callId || '', select.value);
                select.addEventListener('change', () => renderOrderProducts(select.dataset.callId || '', select.value));
            });

            function findProduct(id) {
                return catalog.find((product) => String(product.id) === String(id));
            }

            function findVariant(product, id) {
                return (product?.variants || []).find((variant) => String(variant.id) === String(id));
            }

            function money(value) {
                return Number.parseFloat(value || 0).toFixed(2);
            }

            function orderTotals(subtotal) {
                const discountPercent = subtotal < 4000
                    ? Number.parseFloat(commercialRules.discountBelow4000Percent || 0)
                    : Number.parseFloat(commercialRules.discountAbove4000Percent || 0);
                const discount = Math.min(subtotal, subtotal * Math.max(0, Math.min(100, discountPercent)) / 100);

                return {
                    subtotal,
                    discount,
                    total: Math.max(0, subtotal - discount)
                };
            }

            function setAvailability(row, variant) {
                const status = row.querySelector('.ivr-availability-status');

                if (!status) {
                    return;
                }

                status.classList.remove('available', 'unavailable');

                if (!variant) {
                    status.innerHTML = '<i class="ti ti-info-circle"></i><span>Select variant</span>';
                    return;
                }

                const quantity = Number.parseInt(variant.quantity || 0, 10);

                if (variant.available) {
                    status.classList.add('available');
                    status.innerHTML = '<i class="ti ti-circle-check"></i><span>Available: ' + quantity + '</span>';
                } else {
                    status.classList.add('unavailable');
                    status.innerHTML = '<i class="ti ti-alert-circle"></i><span>Unavailable</span>';
                }
            }

            function displayUnitPrice(price, gstRate, taxIncluded) {
                const amount = Number.parseFloat(price || '0');
                const rate = Math.max(0, Number.parseFloat(gstRate || '0'));

                if (!taxIncluded || rate <= 0) {
                    return amount;
                }

                return amount / (1 + (rate / 100));
            }

            function syncTotals(form) {
                const grossSubtotal = Array.from(form.querySelectorAll('.ivr-product-row')).reduce((sum, row) => {
                    const quantity = Math.max(1, Number.parseInt(row.querySelector('.ivr-quantity-input')?.value || '1', 10));
                    const price = Number.parseFloat(row.querySelector('.ivr-unit-price-input')?.value || '0');
                    return sum + (quantity * price);
                }, 0);
                let itemDiscountTotal = 0;
                let taxTotal = 0;
                let taxPayableTotal = 0;

                Array.from(form.querySelectorAll('.ivr-product-row')).forEach((row) => {
                    const quantity = Math.max(1, Number.parseInt(row.querySelector('.ivr-quantity-input')?.value || '1', 10));
                    const price = Number.parseFloat(row.querySelector('.ivr-unit-price-input')?.value || '0');
                    const percent = Math.max(0, Math.min(100, Number.parseFloat(row.querySelector('.ivr-discount-input')?.value || '0')));
                    const gstRate = Math.max(0, Number.parseFloat(row.querySelector('.ivr-gst-rate-input')?.value || '0'));
                    const taxIncluded = row.querySelector('.ivr-tax-included-input')?.value === '1';
                    const lineTotal = quantity * price;
                    const discountAmount = Math.round(lineTotal * (percent / 100) * 100) / 100;
                    const taxableAmount = Math.max(0, lineTotal - discountAmount);
                    const taxAmount = gstRate > 0
                        ? (taxIncluded
                            ? Math.round((taxableAmount - (taxableAmount / (1 + (gstRate / 100)))) * 100) / 100
                            : Math.round((taxableAmount * gstRate / 100) * 100) / 100)
                        : 0;

                    itemDiscountTotal += discountAmount;
                    taxTotal += taxAmount;
                    taxPayableTotal += taxIncluded ? 0 : taxAmount;
                });

                const netSubtotal = Math.max(0, grossSubtotal - itemDiscountTotal);
                const totals = orderTotals(netSubtotal);
                const subtotalEl = form.querySelector('.ivr-order-subtotal');
                const discountEl = form.querySelector('.ivr-order-discount');
                const taxEl = form.querySelector('.ivr-order-tax');
                const totalEl = form.querySelector('.ivr-order-total');
                const amountInput = form.querySelector('.ivr-amount-input');
                const action = form.querySelector('.ivr-action-select')?.value;
                const totalDiscount = Math.min(grossSubtotal, itemDiscountTotal + totals.discount);
                const finalTotal = Math.max(0, netSubtotal - totals.discount + taxPayableTotal);

                if (subtotalEl) {
                    subtotalEl.textContent = money(grossSubtotal);
                }

                if (discountEl) {
                    discountEl.textContent = money(totalDiscount);
                }

                if (taxEl) {
                    taxEl.textContent = money(taxTotal);
                }

                if (totalEl) {
                    totalEl.textContent = money(finalTotal);
                }

                if (amountInput && action !== 'partial_payment') {
                    amountInput.value = money(finalTotal);
                }

                syncPartialMinimum(form);
            }

            function syncPartialMinimum(form) {
                let action = form.querySelector('.ivr-action-select')?.value;
                const actionSelect = form.querySelector('.ivr-action-select');
                const amountInput = form.querySelector('.ivr-amount-input');
                const minimumHelp = form.querySelector('.ivr-partial-minimum-help');

                if (!amountInput || !minimumHelp) {
                    return;
                }

                const total = Number.parseFloat(form.querySelector('.ivr-order-total')?.textContent || amountInput.value || '0');
                const fullPaymentThreshold = Number.parseFloat(commercialRules.partialFullPaymentThreshold || 5000);
                const partialAllowed = total < fullPaymentThreshold;
                const percent = total >= 4000 && total < fullPaymentThreshold
                    ? 50
                    : (total < 3000
                        ? 30
                        : (total < 4000
                            ? Number.parseFloat(commercialRules.partialMinimumBelow4000Percent || 0)
                            : Number.parseFloat(commercialRules.partialMinimumAbove4000Percent || 0)));
                const minimumAmount = total * Math.max(0, Math.min(100, percent)) / 100;
                form.dataset.orderTotal = String(total);
                form.dataset.partialMinimum = String(minimumAmount);
                const partialRadio = form.querySelector('.ivr-action-radio[value="partial_payment"]');
                const partialCard = partialRadio?.closest('.ivr-action-card');

                if (partialRadio) {
                    partialRadio.disabled = !partialAllowed;
                }

                if (partialCard) {
                    partialCard.classList.toggle('opacity-50', !partialAllowed);
                }

                if (!partialAllowed && action === 'partial_payment') {
                    if (actionSelect) {
                        actionSelect.value = 'pay_now';
                    }

                    form.querySelectorAll('.ivr-action-radio').forEach((radio) => {
                        radio.checked = radio.value === 'pay_now';
                    });

                    amountInput.readOnly = true;
                    amountInput.value = money(total);
                    action = 'pay_now';

                    const amountLabel = form.querySelector('.ivr-amount-label');
                    const help = form.querySelector('.ivr-action-help');

                    if (amountLabel) {
                        amountLabel.textContent = 'Payment Link Amount';
                    }

                    if (help) {
                        help.textContent = 'Customer and delivery address are required. The linked order will be updated, then a full PayU payment link will be sent through the enabled channels.';
                    }
                }

                amountInput.min = action === 'partial_payment' && minimumAmount > 0 ? money(minimumAmount) : '1';
                minimumHelp.classList.toggle('d-none', partialAllowed ? (action !== 'partial_payment' || minimumAmount <= 0) : false);
                minimumHelp.textContent = !partialAllowed
                    ? 'Partial payment is not available for orders of Rs. ' + money(fullPaymentThreshold) + ' or above. Use Pay Now for full payment.'
                    : (action === 'partial_payment' && minimumAmount > 0
                    ? 'Minimum partial payment: Rs. ' + money(minimumAmount) + ' (' + money(percent) + '%)'
                    : '');
            }

            function syncVariant(row) {
                const product = findProduct(row.querySelector('.ivr-product-select')?.value);
                const variant = findVariant(product, row.querySelector('.ivr-variant-select')?.value);

                row.querySelector('.ivr-product-name-input').value = product?.name || '';
                row.querySelector('.ivr-sku-input').value = variant?.sku || product?.sku || '';
                row.querySelector('.ivr-unit-price-input').value = money(variant?.price || 0);
                row.querySelector('.ivr-unit-price-display').value = money(displayUnitPrice(variant?.price || 0, variant?.gst_rate || 0, variant?.tax_included || false));
                row.querySelector('.ivr-gst-rate-input').value = money(variant?.gst_rate || 0);
                row.querySelector('.ivr-tax-included-input').value = variant?.tax_included ? '1' : '0';
                row.querySelector('.ivr-tax-display').textContent = variant
                    ? money(variant.gst_rate || 0) + '% ' + ((variant.tax_included || false) ? 'incl.' : 'excl.')
                    : 'N/A';

                setAvailability(row, variant);
                syncTotals(row.closest('form'));
            }

            function rebuildVariants(row, selectedVariant = null) {
                const product = findProduct(row.querySelector('.ivr-product-select')?.value);
                const variantSelect = row.querySelector('.ivr-variant-select');
                const variants = product?.variants || [];

                variantSelect.innerHTML = '<option value="">Select variant</option>';
                variantSelect.disabled = variants.length === 0;

                variants.forEach((variant) => {
                    const option = document.createElement('option');
                    option.value = variant.id;
                    option.textContent = variant.name + ' / Rs. ' + money(displayUnitPrice(variant.price, variant.gst_rate || 0, variant.tax_included || false)) + ' / ' + (variant.available ? 'Available ' + variant.quantity : 'Unavailable');
                    variantSelect.appendChild(option);
                });

                if (product && variants.length === 0) {
                    const option = document.createElement('option');
                    option.value = '';
                    option.textContent = 'No variants found';
                    variantSelect.appendChild(option);
                }

                if (selectedVariant && findVariant(product, selectedVariant)) {
                    variantSelect.value = selectedVariant;
                } else if (variants.length === 1) {
                    variantSelect.value = variants[0].id;
                }

                syncVariant(row);

                if (row.closest('.modal')?.classList.contains('show')) {
                    refreshSelect2(variantSelect, row.closest('form'), { placeholder: 'Search variant' });
                }
            }

            function productOptions(selectedProduct = '') {
                return ['<option value="">Select product</option>'].concat(catalog.map((product) => {
                    const selected = String(product.id) === String(selectedProduct) ? ' selected' : '';
                    return '<option value="' + product.id + '"' + selected + '>' + product.name + '</option>';
                })).join('');
            }

            function initSelect2(select, form, options = {}) {
                if (!window.jQuery || !jQuery.fn.select2 || jQuery(select).hasClass('select2-hidden-accessible')) {
                    return;
                }

                jQuery(select).select2({
                    width: '100%',
                    dropdownParent: jQuery(form.closest('.modal-content')),
                    allowClear: true,
                    ...options
                });
            }

            function refreshSelect2(select, form, options = {}) {
                if (!window.jQuery || !jQuery.fn.select2) {
                    return;
                }

                const $select = jQuery(select);

                if ($select.hasClass('select2-hidden-accessible')) {
                    $select.select2('destroy');
                }

                initSelect2(select, form, options);
            }

            function refreshFormSelect2(form) {
                const customerSelect = form.querySelector('.ivr-customer-select');
                const productPanel = form.querySelector('.ivr-product-panel');

                refreshSelect2(customerSelect, form, {
                    tags: true,
                    placeholder: customerSelect?.dataset.placeholder,
                    ajax: {
                        url: '{{ route('ivr.search-suggestions') }}',
                        dataType: 'json',
                        delay: 250,
                        data: function (params) {
                            return {
                                type: 'customers',
                                q: params.term || ''
                            };
                        },
                        processResults: function (data) {
                            return {
                                results: (data.results || []).map(function (customer) {
                                    const label = [
                                        customer.name || 'Customer',
                                        customer.phone || '-',
                                        customer.email || '-'
                                    ].join(' | ');

                                    return {
                                        id: customer.id,
                                        text: label,
                                        customer: customer
                                    };
                                })
                            };
                        },
                        cache: true
                    },
                    createTag: function (params) {
                        const term = jQuery.trim(params.term);

                        if (term === '') {
                            return null;
                        }

                        return { id: 'new:' + term, text: term };
                    }
                });

                if (productPanel?.classList.contains('d-none')) {
                    return;
                }

                form.querySelectorAll('.ivr-product-select').forEach((select) => {
                    refreshSelect2(select, form, { placeholder: 'Search product' });
                });

                form.querySelectorAll('.ivr-variant-select').forEach((select) => {
                    refreshSelect2(select, form, { placeholder: 'Search variant' });
                });
            }

            function bindSelectChange(select, handler) {
                if (window.jQuery) {
                    jQuery(select).off('change.ivrProducts').on('change.ivrProducts', handler);
                    return;
                }

                select.addEventListener('change', handler);
            }

            function inferNewCustomer(form, value) {
                const trimmed = String(value || '').trim();

                form.querySelector('.ivr-customer-id').value = '';
                form.querySelector('.ivr-customer-name').value = '';
                form.querySelector('.ivr-customer-phone').value = '';
                form.querySelector('.ivr-customer-alternate-phone').value = '';
                form.querySelector('.ivr-customer-email').value = '';

                if (trimmed.includes('@')) {
                    form.querySelector('.ivr-customer-email').value = trimmed;
                } else if ((trimmed.match(/\d/g) || []).length >= 8) {
                    form.querySelector('.ivr-customer-phone').value = trimmed;
                } else {
                    form.querySelector('.ivr-customer-name').value = trimmed;
                }
            }

            function fillCustomer(form, customer) {
                form.querySelector('.ivr-customer-id').value = customer.id || '';
                form.querySelector('.ivr-customer-name').value = customer.name || '';
                form.querySelector('.ivr-customer-phone').value = customer.phone || '';
                form.querySelector('.ivr-customer-alternate-phone').value = customer.alternate_phone || '';
                form.querySelector('.ivr-customer-email').value = customer.email || '';

                if (customer.address && !form.querySelector('[data-address-field="1"][readonly]')) {
                    form.querySelector('.ivr-address1').value = customer.address.address1 || '';
                    form.querySelector('.ivr-address2').value = customer.address.address2 || '';
                    form.querySelector('.ivr-city').value = customer.address.city || '';
                    form.querySelector('.ivr-state').value = customer.address.state || '';
                    form.querySelector('.ivr-pincode').value = customer.address.pincode || '';
                }
            }

            function resetOrderChoiceForSelectedCustomer(form, customerId) {
                const currentCustomerId = form.querySelector('.ivr-customer-id')?.defaultValue || '';
                const orderIdInput = form.querySelector('.ivr-order-id-input');

                if (String(customerId || '') === String(currentCustomerId || '')) {
                    return;
                }

                form.querySelectorAll('.ivr-order-mode-radio').forEach((radio) => {
                    radio.checked = radio.value === 'new';
                });

                if (orderIdInput) {
                    orderIdInput.value = '';
                }
            }

            function addProductRow(form, values = {}) {
                const container = form.querySelector('.ivr-product-rows');
                const index = Number.parseInt(container.dataset.nextIndex || '0', 10);
                container.dataset.nextIndex = String(index + 1);

                const row = document.createElement('div');
                row.className = 'ivr-product-row mb-2';
                row.innerHTML =
                    '<div class="row g-2 align-items-end">' +
                        '<div class="col-lg-3 col-md-6">' +
                            '<label class="form-label">Product</label>' +
                            '<select name="product_items[' + index + '][product_id]" class="form-select ivr-product-select">' + productOptions(values.product_id || '') + '</select>' +
                            '<input type="hidden" name="product_items[' + index + '][product_name]" class="ivr-product-name-input" value="">' +
                        '</div>' +
                        '<div class="col-lg-3 col-md-6">' +
                            '<label class="form-label">Variant</label>' +
                            '<select name="product_items[' + index + '][product_variant_id]" class="form-select ivr-variant-select"><option value="">Select variant</option></select>' +
                        '</div>' +
                        '<div class="col-lg-1 col-md-2">' +
                            '<label class="form-label">Qty</label>' +
                            '<input type="number" name="product_items[' + index + '][quantity]" class="form-control ivr-quantity-input" value="' + (values.quantity || 1) + '" min="1">' +
                        '</div>' +
                        '<div class="col-lg-2 col-md-3">' +
                            '<label class="form-label">Unit Price</label>' +
                            '<input type="number" class="form-control ivr-unit-price-display" value="' + money(displayUnitPrice(values.unit_price || 0, values.gst_rate || 0, values.tax_included || false)) + '" min="0" step="0.01" readonly>' +
                            '<input type="hidden" name="product_items[' + index + '][unit_price]" class="ivr-unit-price-input" value="' + money(values.unit_price || 0) + '">' +
                        '</div>' +
                        '<div class="col-lg-2 col-md-3">' +
                            '<label class="form-label">Tax</label>' +
                            '<div class="form-control form-control-sm text-muted py-2 ivr-tax-display">' +
                                (values.gst_rate ? money(values.gst_rate) + '% ' + ((values.tax_included || false) ? 'incl.' : 'excl.') : 'N/A') +
                            '</div>' +
                        '</div>' +
                        '<div class="col-lg-1 col-md-2">' +
                            '<label class="form-label">Discount (%)</label>' +
                            '<input type="number" name="product_items[' + index + '][discount]" class="form-control ivr-discount-input" value="' + money(values.discount || 0) + '" min="0" max="100" step="0.01">' +
                        '</div>' +
                        '<div class="col-lg-2 col-md-4 d-flex align-items-center justify-content-between gap-2">' +
                            '<div class="ivr-availability-pill ivr-availability-status flex-shrink-1"><i class="ti ti-info-circle"></i><span>Select variant</span></div>' +
                            '<div class="d-flex align-items-center flex-shrink-0">' +
                                '<input type="hidden" name="product_items[' + index + '][sku]" class="ivr-sku-input" value="' + (values.sku || '') + '">' +
                            '<input type="hidden" name="product_items[' + index + '][gst_rate]" class="ivr-gst-rate-input" value="' + (values.gst_rate || 0) + '">' +
                            '<input type="hidden" name="product_items[' + index + '][tax_included]" class="ivr-tax-included-input" value="' + ((values.tax_included || false) ? '1' : '0') + '">' +
                                '<button type="button" class="btn btn-outline-secondary ivr-remove-product" aria-label="Remove product"><i class="ti ti-trash"></i></button>' +
                            '</div>' +
                        '</div>' +
                    '</div>';

                container.appendChild(row);
                bindSelectChange(row.querySelector('.ivr-product-select'), () => rebuildVariants(row));
                bindSelectChange(row.querySelector('.ivr-variant-select'), () => syncVariant(row));
                row.querySelector('.ivr-quantity-input').addEventListener('input', () => syncTotals(form));
                row.querySelector('.ivr-unit-price-input').addEventListener('input', () => syncTotals(form));
                row.querySelector('.ivr-discount-input').addEventListener('input', () => syncTotals(form));
                row.querySelector('.ivr-remove-product').addEventListener('click', () => {
                    row.remove();
                    if (!container.querySelector('.ivr-product-row')) {
                        addProductRow(form);
                    }
                    syncTotals(form);
                });

                rebuildVariants(row, values.product_variant_id || null);
                if (form.closest('.modal')?.classList.contains('show') && !row.closest('.ivr-product-panel')?.classList.contains('d-none')) {
                    initSelect2(row.querySelector('.ivr-product-select'), form, { placeholder: 'Search product' });
                    initSelect2(row.querySelector('.ivr-variant-select'), form, { placeholder: 'Search variant' });
                }

                syncTotals(form);
            }

            function resetLinkSentState(form) {
                form.dataset.linkSent = '';

                const btn = form.querySelector('.ivr-send-link-btn');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="ti ti-send me-1"></i>Send Link';
                }

                const feedback = form.querySelector('.ivr-send-link-feedback');
                if (feedback) {
                    feedback.classList.add('d-none');
                    feedback.textContent = '';
                }
            }

            document.querySelectorAll('[id^="callActionModal"] form').forEach((form) => {
                const leadType = form.querySelector('.ivr-lead-type-select');
                const productPanel = form.querySelector('.ivr-product-panel');
                const queryField = form.querySelector('.ivr-query-field');
                const actionSelect = form.querySelector('.ivr-action-select');
                const actionRadios = form.querySelectorAll('.ivr-action-radio');
                const customerSelect = form.querySelector('.ivr-customer-select');
                const productRows = form.querySelector('.ivr-product-rows');
                const orderModeRadios = form.querySelectorAll('.ivr-order-mode-radio');

                function setAction(value) {
                    actionSelect.value = value;
                    actionRadios.forEach((radio) => {
                        radio.checked = radio.value === value;
                    });
                    syncAction();

                    if (value === 'partial_payment') {
                        const amountInput = form.querySelector('.ivr-amount-input');
                        const total = Number.parseFloat(form.dataset.orderTotal || '0');
                        const minimumAmount = Number.parseFloat(form.dataset.partialMinimum || '0');
                        const currentValue = Number.parseFloat(amountInput?.value || '0');

                        if (amountInput && total > 0 && (!Number.isFinite(currentValue) || currentValue <= 0 || currentValue >= total)) {
                            const suggested = minimumAmount > 0 ? minimumAmount : Math.max(1, Math.round((total / 2) * 100) / 100);
                            amountInput.value = money(Math.min(suggested, total - 0.01));
                            syncPartialMinimum(form);
                        }
                    }
                }

                function syncLeadType() {
                    const isProductBuying = leadType.value === 'product_buying';
                    productPanel.classList.toggle('d-none', !isProductBuying);
                    queryField.classList.toggle('d-none', isProductBuying);

                    form.querySelectorAll('.ivr-product-action').forEach((card) => {
                        card.classList.toggle('d-none', !isProductBuying);
                        card.querySelector('input').disabled = !isProductBuying;
                    });

                    if (!isProductBuying && ['pay_now', 'pay_later', 'partial_payment'].includes(actionSelect.value)) {
                        setAction('follow_up');
                        return;
                    }

                    if (isProductBuying && !actionSelect.value) {
                        setAction('pay_now');
                        return;
                    }

                    syncAction();

                    if (isProductBuying && form.closest('.modal')?.classList.contains('show')) {
                        form.querySelectorAll('.ivr-product-select').forEach((select) => {
                            refreshSelect2(select, form, { placeholder: 'Search product' });
                        });

                        form.querySelectorAll('.ivr-variant-select').forEach((select) => {
                            refreshSelect2(select, form, { placeholder: 'Search variant' });
                        });
                    }
                }

                function syncAction() {
                    const action = actionSelect.value;
                    const paymentPanel = form.querySelector('.ivr-payment-panel');
                    const followupPanel = form.querySelector('.ivr-followup-panel');
                    const amountLabel = form.querySelector('.ivr-amount-label');
                    const help = form.querySelector('.ivr-action-help');
                    const sendLinkBtn = form.querySelector('.ivr-send-link-btn');

                    const requiresPayment = ['pay_now', 'partial_payment'].includes(action);
                    const createsDeliveryOrder = ['pay_now', 'partial_payment', 'pay_later'].includes(action);
                    const amountInput = form.querySelector('.ivr-amount-input');

                    paymentPanel.classList.toggle('d-none', !requiresPayment);
                    followupPanel.classList.toggle('d-none', action !== 'follow_up');
                    form.querySelectorAll('[data-shipment-required]').forEach((input) => {
                        input.required = createsDeliveryOrder;
                    });

                    if (sendLinkBtn) {
                        sendLinkBtn.classList.toggle('d-none', !requiresPayment);
                    }

                    if (!requiresPayment) {
                        resetLinkSentState(form);
                    }

                    if (amountInput) {
                        amountInput.disabled = !requiresPayment;
                        amountInput.readOnly = action === 'pay_now';
                    }

                    if (amountLabel) {
                        amountLabel.textContent = action === 'partial_payment' ? 'Partial Payment Amount' : 'Payment Link Amount';
                    }

                    const messages = {
                        pay_now: 'Customer and delivery address are required. The linked order will be updated, then a full PayU payment link will be sent through the enabled channels.',
                        partial_payment: 'Customer and delivery address are required. Enter the amount to collect now; the partial payment link will be sent through the enabled channels.',
                        pay_later: 'Customer and delivery address are required. The linked order will be updated and kept as COD with payment pending.',
                        follow_up: 'No order will be placed. Save a follow-up date and remarks.',
                        cancel: 'The linked order will be cancelled with these remarks when an order is attached.'
                    };

                    help.textContent = messages[action] || '';
                    syncTotals(form);
                    syncPartialMinimum(form);
                }

                leadType.addEventListener('change', syncLeadType);
                actionRadios.forEach((radio) => {
                    radio.addEventListener('change', () => {
                        if (radio.checked) {
                            setAction(radio.value);
                        }
                    });
                });
                form.querySelector('.ivr-amount-input')?.addEventListener('input', () => syncPartialMinimum(form));
                form.querySelector('.ivr-add-product').addEventListener('click', () => addProductRow(form));

                jQuery(customerSelect).on('change', function () {
                    const value = String(this.value || '');
                    const selectedData = jQuery(this).select2('data')?.[0];
                    const customer = selectedData?.customer || customers.find((item) => String(item.id) === value);

                    if (customer) {
                        if (!customers.find((item) => String(item.id) === String(customer.id))) {
                            customers.push(customer);
                        }

                        fillCustomer(form, customer);
                        resetOrderChoiceForSelectedCustomer(form, customer.id);
                    } else if (value.startsWith('new:')) {
                        inferNewCustomer(form, value.slice(4));
                        resetOrderChoiceForSelectedCustomer(form, '');
                    }
                });

                const initialScript = productRows.querySelector('.ivr-initial-items');
                const itemsByOrderId = initialScript ? JSON.parse(initialScript.textContent || '{}') : {};
                const initialActionsScript = productRows.querySelector('.ivr-initial-actions');
                const actionsByOrderId = initialActionsScript ? JSON.parse(initialActionsScript.textContent || '{}') : {};
                const defaultOrderId = initialScript?.dataset.defaultOrderId || '';
                const orderIdInput = form.querySelector('.ivr-order-id-input');

                function resetProductRows(items = []) {
                    productRows.innerHTML = '';
                    productRows.dataset.nextIndex = '0';

                    if (items.length > 0) {
                        items.forEach((item) => addProductRow(form, item));
                    } else {
                        addProductRow(form);
                    }
                }

                resetProductRows(itemsByOrderId[defaultOrderId] || []);
                if (defaultOrderId && actionsByOrderId[defaultOrderId]) {
                    setAction(actionsByOrderId[defaultOrderId]);
                }

                orderModeRadios.forEach((radio) => {
                    radio.addEventListener('change', () => {
                        if (!radio.checked) {
                            return;
                        }

                        const orderId = radio.value === 'existing' ? (radio.dataset.orderId || '') : '';

                        if (orderIdInput) {
                            orderIdInput.value = orderId;
                        }

                        resetProductRows(radio.value === 'existing' ? (itemsByOrderId[orderId] || []) : []);
                        const mappedAction = radio.value === 'existing'
                            ? actionsByOrderId[orderId]
                            : actionsByOrderId.new;

                        if (mappedAction) {
                            setAction(mappedAction);
                        }
                    });
                });

                const sendLinkBtn = form.querySelector('.ivr-send-link-btn');
                const sendLinkFeedback = form.querySelector('.ivr-send-link-feedback');

                function showLinkFeedback(message, isError) {
                    if (!sendLinkFeedback) {
                        return;
                    }

                    sendLinkFeedback.textContent = message;
                    sendLinkFeedback.classList.remove('d-none', 'text-success', 'text-danger');
                    sendLinkFeedback.classList.add(isError ? 'text-danger' : 'text-success');
                }

                if (sendLinkBtn) {
                    sendLinkBtn.addEventListener('click', async () => {
                        if (!form.reportValidity()) {
                            return;
                        }

                        sendLinkBtn.disabled = true;
                        sendLinkBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sending…';

                        try {
                            // form.action is shadowed by the hidden <input name="action">
                            // in this form, so the URL must be read via getAttribute().
                            const response = await fetch(form.getAttribute('action'), {
                                method: 'POST',
                                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                                body: new FormData(form),
                            });

                            const data = await response.json().catch(() => ({}));

                            if (!response.ok) {
                                const errors = data.errors
                                    ? Object.values(data.errors).flat().join(' ')
                                    : (data.message || 'Unable to send the payment link.');
                                showLinkFeedback(errors, true);
                                sendLinkBtn.disabled = false;
                                sendLinkBtn.innerHTML = '<i class="ti ti-send me-1"></i>Send Link';
                                return;
                            }

                            form.dataset.linkSent = '1';
                            showLinkFeedback(data.message || 'Payment link sent successfully.', false);
                            sendLinkBtn.disabled = false;
                            sendLinkBtn.innerHTML = '<i class="ti ti-rotate me-1"></i>Resend Link';
                        } catch (error) {
                            showLinkFeedback('Unable to send the payment link. Please try again.', true);
                            sendLinkBtn.disabled = false;
                            sendLinkBtn.innerHTML = '<i class="ti ti-send me-1"></i>Send Link';
                        }
                    });
                }

                form.addEventListener('submit', (event) => {
                    if (form.dataset.linkSent === '1') {
                        event.preventDefault();
                        bootstrap.Modal.getInstance(form.closest('.modal'))?.hide();
                    }
                });

                syncLeadType();

                form.closest('.modal')?.addEventListener('shown.bs.modal', () => {
                    refreshFormSelect2(form);
                });

                form.closest('.modal')?.addEventListener('hidden.bs.modal', () => {
                    resetLinkSentState(form);
                });
            });

            (function () {
                const modalEl = document.getElementById('ivrUpdateFollowupModal');
                const form = document.getElementById('ivrUpdateFollowupForm');
                const followupIdInput = document.getElementById('ivrUpdateFollowupId');
                const followupAtInput = document.getElementById('ivrUpdateFollowupAt');
                const remarksInput = document.getElementById('ivrUpdateFollowupRemarks');
                const subtitle = document.getElementById('ivrUpdateFollowupSubtitle');

                if (!modalEl || !form || !followupIdInput || !followupAtInput || !remarksInput) {
                    return;
                }

                const modal = new bootstrap.Modal(modalEl);

                document.addEventListener('click', (event) => {
                    const button = event.target.closest('.ivr-followup-edit-btn');

                    if (!button) {
                        return;
                    }

                    form.action = button.dataset.actionUrl || '';
                    followupIdInput.value = button.dataset.followupId || '';
                    followupAtInput.value = button.dataset.followupAt || '';
                    remarksInput.value = button.dataset.followupRemarks || '';

                    if (subtitle) {
                        subtitle.textContent = `Change the callback date and remarks for ${button.dataset.customerName || 'this customer'}.`;
                    }

                    modal.show();
                    window.setTimeout(() => followupAtInput.focus(), 150);
                });
            })();
        });

        // Global search box with live suggestions for the IVR call filter bar
        (function () {
            const input = document.getElementById('ivrGlobalSearch');
            if (!input) return;

            const form = document.getElementById('ivrFilterForm');
            const box = input.closest('.ivr-search-box');
            const suggestionsEl = document.getElementById('ivrSearchSuggestions');
            const clearBtn = box.querySelector('.ivr-search-clear');
            const spinner = box.querySelector('.ivr-search-spinner');
            const suggestUrl = '{{ route('ivr.search-suggestions') }}';

            let debounceTimer = null;
            let activeController = null;
            let activeIndex = -1;
            let currentResults = [];

            function escapeHtml(str) {
                return String(str ?? '').replace(/[&<>"']/g, (c) => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
                }[c]));
            }

            function closeSuggestions() {
                suggestionsEl.classList.remove('show');
                suggestionsEl.innerHTML = '';
                activeIndex = -1;
                currentResults = [];
            }

            function renderResults(results) {
                currentResults = results;
                activeIndex = -1;

                if (!results.length) {
                    suggestionsEl.innerHTML = '<div class="ivr-search-empty">No matching customers or orders found.</div>';
                    suggestionsEl.classList.add('show');
                    return;
                }

                suggestionsEl.innerHTML = results.map((r, i) => `
                    <div class="ivr-search-suggestion" data-index="${i}" data-value="${escapeHtml(r.value)}">
                        <span class="ivr-search-suggestion-icon"><i class="ti ti-user"></i></span>
                        <div class="flex-grow-1 min-w-0">
                            <div class="ivr-search-suggestion-name">${escapeHtml(r.name)}</div>
                            <div class="ivr-search-suggestion-meta">
                                ${r.phone ? `<span><i class="ti ti-phone fs-12"></i>${escapeHtml(r.phone)}</span>` : ''}
                                ${r.order ? `<span><i class="ti ti-receipt fs-12"></i>${escapeHtml(r.order)}</span>` : ''}
                                ${r.reference ? `<span><i class="ti ti-hash fs-12"></i>${escapeHtml(r.reference)}</span>` : ''}
                            </div>
                        </div>
                        <i class="ti ti-arrow-up-right fs-14 text-muted"></i>
                    </div>
                `).join('');
                suggestionsEl.classList.add('show');
            }

            function highlight(index) {
                suggestionsEl.querySelectorAll('.ivr-search-suggestion').forEach((el) => el.classList.remove('is-active'));
                if (index < 0 || index >= currentResults.length) return;
                const el = suggestionsEl.querySelector(`.ivr-search-suggestion[data-index="${index}"]`);
                el?.classList.add('is-active');
                el?.scrollIntoView({ block: 'nearest' });
            }

            function selectResult(value) {
                input.value = value;
                closeSuggestions();
                clearBtn.classList.remove('d-none');
                form.submit();
            }

            function fetchSuggestions(term) {
                if (activeController) activeController.abort();
                activeController = new AbortController();
                spinner.classList.remove('d-none');

                fetch(`${suggestUrl}?q=${encodeURIComponent(term)}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    signal: activeController.signal,
                })
                    .then((res) => res.ok ? res.json() : Promise.reject())
                    .then((data) => renderResults(data.results || []))
                    .catch((err) => { if (err?.name !== 'AbortError') closeSuggestions(); })
                    .finally(() => spinner.classList.add('d-none'));
            }

            input.addEventListener('input', () => {
                const term = input.value.trim();
                clearBtn.classList.toggle('d-none', term === '');
                clearTimeout(debounceTimer);

                if (term.length < 2) {
                    closeSuggestions();
                    return;
                }

                debounceTimer = setTimeout(() => fetchSuggestions(term), 250);
            });

            input.addEventListener('keydown', (e) => {
                if (!suggestionsEl.classList.contains('show') || !currentResults.length) {
                    if (e.key === 'Enter') return; // allow normal form submit
                }

                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    activeIndex = Math.min(activeIndex + 1, currentResults.length - 1);
                    highlight(activeIndex);
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    activeIndex = Math.max(activeIndex - 1, 0);
                    highlight(activeIndex);
                } else if (e.key === 'Enter' && activeIndex >= 0) {
                    e.preventDefault();
                    selectResult(currentResults[activeIndex].value);
                } else if (e.key === 'Escape') {
                    closeSuggestions();
                }
            });

            suggestionsEl.addEventListener('click', (e) => {
                const item = e.target.closest('.ivr-search-suggestion');
                if (!item) return;
                selectResult(item.dataset.value);
            });

            clearBtn.addEventListener('click', () => {
                input.value = '';
                clearBtn.classList.add('d-none');
                closeSuggestions();
                form.submit();
            });

            document.addEventListener('click', (e) => {
                if (!box.contains(e.target)) closeSuggestions();
            });
        })();

        // Click-to-open detailed modal for IVR call cards
        (function () {
            const modalHtml = `
                <div class="modal fade" id="ivrCallModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-xl modal-dialog-centered ivr-modal">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Call details</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body p-3" id="ivrCallModalBody" style="max-height:70vh; overflow:auto;"></div>
                        </div>
                    </div>
                </div>`;

            document.body.insertAdjacentHTML('beforeend', modalHtml);

            const ivrModalEl = document.getElementById('ivrCallModal');

            const detailUrlTemplate = '{{ url('/admin/ivr/call/{call}/detail') }}';

            async function openCallModal(card, e) {
                // avoid opening when clicking control elements
                if (e && e.target && e.target.closest && e.target.closest('a,button,input,select,textarea')) return;

                const callId = card.dataset.callId;
                const url = detailUrlTemplate.replace('{call}', encodeURIComponent(callId));
                const body = document.getElementById('ivrCallModalBody');

                body.innerHTML = '<div class="text-center py-5">Loading call details…</div>';

                try {
                    const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!res.ok) throw new Error('Failed to load');
                    const data = await res.json();
                    body.innerHTML = data.html || '<div class="text-muted small">No details available.</div>';
                } catch (err) {
                    body.innerHTML = '<div class="text-danger small">Unable to load details.</div>';
                }

                const modal = new bootstrap.Modal(ivrModalEl);
                modal.show();
            }

            document.querySelectorAll('.ivr-call-card').forEach((card) => {
                card.style.cursor = 'pointer';
                card.addEventListener('click', function (e) {
                    // do not open modal when clicking on interactive controls
                    if (e.target.closest('[data-bs-toggle]') || e.target.closest('.no-modal')) return;
                    if (e.target.closest('a,button,input,select,textarea')) return;
                    openCallModal(card, e);
                });
            });
        })();

        (function () {
            const modalEl = document.getElementById('ivrCancelFollowupModal');
            const confirmButton = document.getElementById('ivrConfirmCancelFollowupBtn');
            const messageEl = document.getElementById('ivrCancelFollowupModalMessage');

            if (!modalEl || !confirmButton) return;

            const modal = new bootstrap.Modal(modalEl);
            let pendingForm = null;

            document.querySelectorAll('.ivr-cancel-followup-form').forEach((form) => {
                form.addEventListener('submit', function (event) {
                    if (form.dataset.confirmed === '1') {
                        return;
                    }

                    event.preventDefault();
                    pendingForm = form;

                    if (messageEl) {
                        const customerName = form.dataset.customerName || 'this customer';
                        messageEl.textContent = `Cancel the scheduled follow-up for ${customerName}?`;
                    }

                    modal.show();
                });
            });

            confirmButton.addEventListener('click', function () {
                if (!pendingForm) return;

                pendingForm.dataset.confirmed = '1';
                modal.hide();
                pendingForm.submit();
            });

            modalEl.addEventListener('hidden.bs.modal', function () {
                if (pendingForm && pendingForm.dataset.confirmed !== '1') {
                    pendingForm = null;
                }
            });
        })();

    </script>

    <script>
        // Live updates: the summary cards refresh in place on every poll. When the
        // underlying counts change, the page reloads itself to pick up the new/updated
        // call cards — but only once no modal is open and no form field is focused, so
        // an in-progress pay-now/cancel/follow-up action is never interrupted. If busy,
        // the reload is deferred and retried on the next poll instead of being dropped.
        (function () {
            const summaryContainer = document.getElementById('ivrQueueSummary');
            const banner = document.getElementById('ivrQueueUpdateBanner');

            const pollUrl = window.location.href;
            let lastSnapshot = @json($refreshSnapshot ?? null);
            let reloadPending = false;
            let polling = false;
            let pollTimer = null;

            function userIsBusy() {
                if (document.querySelector('.modal.show')) return true;

                const active = document.activeElement;

                return !!active && /^(input|textarea|select)$/i.test(active.tagName);
            }

            function attemptReload() {
                if (userIsBusy()) return;

                if (banner) {
                    banner.classList.remove('d-none');
                    banner.classList.add('d-flex');
                }

                window.location.reload();
            }

            function poll() {
                if (polling || document.hidden) return;
                polling = true;

                fetch(pollUrl, {
                    headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                })
                    .then((response) => (response.ok ? response.json() : null))
                    .then((data) => {
                        if (!data || !data.summary_html) return;

                        if (summaryContainer) {
                            summaryContainer.innerHTML = data.summary_html;
                        }

                        const snapshot = data.refresh_snapshot || JSON.stringify({
                            summary: data.summary,
                            queue: data.queue_snapshot,
                            ongoing: data.ongoing_snapshot,
                        });

                        if (lastSnapshot !== null && snapshot !== lastSnapshot) {
                            reloadPending = true;
                        }
                        lastSnapshot = snapshot;

                        if (reloadPending) attemptReload();
                    })
                    .catch(() => {})
                    .finally(() => {
                        polling = false;
                    });
            }

            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) poll();
            });

            pollTimer = setInterval(poll, 12000);
            window.addEventListener('beforeunload', () => clearInterval(pollTimer));
        })();
    </script>
@endsection
