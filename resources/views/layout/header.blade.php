<!DOCTYPE html>
<html lang="en">

<head>

    <!-- Meta Tags -->
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description"
        content="Dreams POS is a powerful Bootstrap based Inventory Management Admin Template designed for businesses, offering seamless invoicing, project tracking, and estimates.">
    <meta name="keywords"
        content="inventory management, admin dashboard, bootstrap template, invoicing, estimates, business management, responsive admin, POS system">
    <meta name="author" content="Dreams Technologies">
    <meta name="robots" content="index, follow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @stack('title')

    <!-- <script src="/admin/js/theme-script.js" type="4eb94832f85929b2ef942c65-text/javascript"></script> -->

    <!-- Favicon -->
    <link rel="shortcut icon" type="image/x-icon" href="{{ asset('favicon/favicon.ico') }}">

    <!-- Apple Touch Icon -->
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('favicon/apple-touch-icon.png') }}">

    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="/admin/css/bootstrap.min.css">

    <!-- Datetimepicker CSS -->
    <link rel="stylesheet" href="/admin/css/bootstrap-datetimepicker.min.css">

    <!-- animation CSS -->
    <link rel="stylesheet" href="/admin/css/animate.css">

    <!-- Feathericon CSS -->
    <link rel="stylesheet" href="/admin/css/feather.css">

    <!-- Select2 CSS -->
    <link rel="stylesheet" href="/admin/css/select2.min.css">

    <!-- Quill CSS -->
    <link rel="stylesheet" href="/admin/css/quill.snow.css">

    <!-- Bootstrap Tagsinput CSS -->
    <link rel="stylesheet" href="/admin/css/bootstrap-tagsinput.css">

    <!-- Tabler Icon CSS -->
    <link rel="stylesheet" href="/admin/css/tabler-icons.min.css">

    <!-- Datatable CSS -->
    {{-- <link rel="stylesheet" href="/admin/css/dataTables.bootstrap5.min.css"> --}}

    <link rel="stylesheet" href="/dataTables/datatables.min.css">
    {{-- <link rel="stylesheet" href="https://cdn.datatables.net/buttons/1.7.1/css/buttons.bootstrap4.min.css"> --}}

    <!-- Fontawesome CSS -->
    <link rel="stylesheet" href="/admin/css/fontawesome.min.css">
    <link rel="stylesheet" href="/admin/css/all.min.css">

    <!-- Color Picker Css -->
    <link rel="stylesheet" href="/admin/css/nano.min.css">

    <!-- Main CSS -->
    <link rel="stylesheet" href="/admin/css/style.css">

    <style>
        .section-btn.active,
        .sidebar-section-tab.active {
            box-shadow: 0 0 0 3px rgba(0, 0, 0, 0.15);
            font-weight: 600;
        }

        .sidebar-section-tabs {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px;
        }

        .sidebar-section-tab {
            min-height: 38px;
            justify-content: center;
            border-radius: 8px !important;
            font-size: 12px;
            white-space: nowrap;
        }

        .sidebar-section-tab i {
            font-size: 15px;
        }

        .company-sidebar-icon {
            width: 34px;
            height: 34px;
            object-fit: contain;
        }

        .staff-management-menu {
            min-width: min(760px, calc(100vw - 32px));
            padding: 14px;
        }

        .staff-menu-group {
            border: 1px solid rgba(0, 0, 0, 0.08);
            border-radius: 8px;
            background: #fff;
            height: 100%;
            padding: 12px;
        }

        .staff-menu-group-title {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
            font-size: 12px;
            font-weight: 700;
            color: #495057;
            text-transform: uppercase;
        }

        .staff-menu-group-title i {
            color: #198754;
            font-size: 16px;
        }

        .staff-menu-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
            gap: 8px;
        }

        .staff-menu-link {
            display: flex;
            align-items: center;
            gap: 10px;
            min-height: 58px;
            padding: 10px;
            border-radius: 8px;
            color: #1f2937;
            background: #f8f9fa;
            border: 1px solid rgba(0, 0, 0, 0.06);
        }

        .staff-menu-link:hover {
            color: #198754;
            background: #eef8f2;
            border-color: rgba(25, 135, 84, 0.2);
        }

        .staff-menu-link .link-icon {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            color: #198754;
            box-shadow: 0 4px 12px rgba(25, 135, 84, 0.08);
            flex: 0 0 auto;
        }

        .staff-menu-link p {
            margin: 0;
            font-weight: 600;
            line-height: 1.2;
        }

        .staff-menu-link small {
            color: #6c757d;
            display: block;
            font-size: 11px;
            margin-top: 2px;
        }

        .staff-sidebar-label {
            padding: 8px 14px 4px;
            font-size: 11px;
            font-weight: 700;
            color: #6c757d;
            text-transform: uppercase;
        }

        .permission-section {
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 8px;
            background: #f8fafc;
            padding: 10px;
            margin-bottom: 10px;
        }

        .permission-toolbar {
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 8px;
            background: #f8fafc;
            padding: 8px 10px 0;
            margin-bottom: 8px;
        }

        .role-permission-master-modal .modal-content {
            border: 0;
            border-radius: 8px;
        }

        .role-permission-master-modal .modal-body {
            max-height: calc(100vh - 190px);
            overflow: auto;
            background: #f8fafc;
        }

        .role-permission-master-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(110px, 150px)) minmax(220px, 1fr);
            gap: 8px;
            align-items: stretch;
            margin-bottom: 10px;
        }

        .role-permission-master-summary > div {
            min-height: 52px;
            padding: 9px 10px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 8px;
            background: #fff;
        }

        .role-permission-master-summary .summary-value {
            display: block;
            color: #0f172a;
            font-size: 18px;
            font-weight: 700;
            line-height: 1;
        }

        .role-permission-master-summary .summary-label {
            display: block;
            margin-top: 4px;
            color: #64748b;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .permission-search-wrap {
            position: relative;
            display: flex;
            align-items: center;
            padding: 0 !important;
        }

        .permission-search-wrap i {
            position: absolute;
            left: 12px;
            color: #64748b;
            z-index: 1;
        }

        .permission-search-wrap .form-control {
            height: 100%;
            min-height: 52px;
            padding-left: 36px;
            border: 0;
            border-radius: 8px;
            box-shadow: none;
        }

        .permission-section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 8px;
        }

        .permission-section-title {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 0;
            color: #0f172a;
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
            flex: 1;
        }

        .permission-section-title::after {
            content: "";
            flex: 1;
            height: 1px;
            margin-left: 10px;
            background: rgba(15, 23, 42, 0.08);
        }

        .permission-section-actions {
            display: flex;
            align-items: center;
            gap: 6px;
            flex: 0 0 auto;
        }

        .permission-section-actions .btn {
            min-height: 28px;
            padding: 4px 9px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            color: #334155;
            font-size: 11px;
            font-weight: 600;
        }

        .permission-section .row {
            --bs-gutter-x: 6px;
            --bs-gutter-y: 6px;
        }

        .permission-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 5px;
            width: 100%;
        }

        .operation-permission-grid {
            grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
        }

        .permission-item.is-hidden,
        .permission-group-row.is-hidden {
            display: none !important;
        }

        .permission-group-row {
            display: grid;
            grid-template-columns: minmax(155px, 190px) 1fr;
            gap: 0;
            align-items: stretch;
            overflow: hidden;
            margin-bottom: 6px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 8px;
            background: #fff;
        }

        .permission-group-row:first-of-type {
            margin-top: 0;
        }

        .permission-card {
            display: flex;
            align-items: center;
            gap: 8px;
            min-height: 40px;
            width: 100%;
            margin: 0;
            padding: 7px 10px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 8px;
            background: #f8fafc;
            color: #1e293b;
            cursor: pointer;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
        }

        .role-permission-master-modal .permission-card {
            min-height: 44px;
        }

        .role-permission-master-modal .operation-permission-grid .permission-card {
            min-height: 40px;
            background: #fff;
        }

        .permission-card:hover {
            border-color: rgba(25, 135, 84, 0.35);
            background: #f3fbf6;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
        }

        .permission-card:has(.form-check-input:checked) {
            border-color: rgba(25, 135, 84, 0.4);
            background: #eefcf3;
        }

        .permission-card .form-check-input {
            float: none;
            width: 16px;
            height: 16px;
            margin: 0;
            flex: 0 0 auto;
            cursor: pointer;
        }

        .permission-card .form-check-input:checked {
            background-color: #198754;
            border-color: #198754;
        }

        .permission-card .permission-card-text {
            margin: 0;
            min-width: 0;
        }

        .permission-card .fw-semibold {
            display: block;
            font-size: 12.5px;
            line-height: 1.25;
            font-weight: 600 !important;
            color: #0f172a;
        }

        .permission-card small {
            display: block;
            margin-top: 1px;
            font-size: 10.5px;
            line-height: 1.25;
            color: #94a3b8;
        }

        .permission-group-title {
            display: flex;
            align-items: center;
            min-height: 100%;
            margin: 0 !important;
            padding: 8px 10px;
            border-right: 1px solid rgba(15, 23, 42, 0.08);
            background: #f1f5f9;
            color: #334155;
            font-size: 12px;
            font-weight: 700;
            text-transform: none;
            line-height: 1.25;
        }

        .permission-group-row > .permission-grid {
            padding: 6px;
        }

        .permission-matrix-table {
            margin: 0;
            background: #fff;
            color: #1e293b;
            font-size: 12px;
            font-family: inherit;
        }

        .permission-matrix-table th {
            padding: 8px 10px;
            background: #f1f5f9;
            color: #334155;
            font-size: 12px;
            font-weight: 700;
            text-transform: none;
            border-color: rgba(15, 23, 42, 0.08);
            line-height: 1.2;
        }

        .permission-matrix-table td {
            padding: 8px 10px;
            border-color: rgba(15, 23, 42, 0.08);
            font-size: 12px;
            vertical-align: middle;
            line-height: 1.25;
        }

        .permission-matrix-module {
            min-width: 160px;
            color: #1e293b;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: 0;
        }

        .permission-matrix-check {
            width: 16px;
            height: 16px;
            margin: 0;
        }

        .permission-matrix-table .form-check-input:checked {
            background-color: #198754;
            border-color: #198754;
        }

        .permission-matrix-na {
            color: #94a3b8;
            font-size: 12px;
            font-weight: 600;
        }

        .permission-config-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px;
            margin-top: 8px;
            margin-bottom: 10px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 8px;
            background: #fff;
        }

        .permission-config-copy {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }

        .permission-config-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 8px;
            background: #e8f5ee;
            color: #198754;
            font-size: 18px;
            flex: 0 0 auto;
        }

        .permission-config-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex: 0 0 auto;
        }

        .permission-config-toggle {
            min-height: 36px;
            white-space: nowrap;
        }

        .permission-config-status {
            display: inline-flex;
            align-items: center;
            min-height: 28px;
            padding: 4px 9px;
            border-radius: 999px;
            background: #e8f5ee;
            color: #198754;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .permission-config-panel {
            padding: 10px;
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 8px;
            background: #f8fafc;
        }

        .call-notif-panel .notification-icon {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            background: #f1f5f9;
            color: #475569;
            font-size: 17px;
        }

        .call-notif-panel .notification-icon.is-success {
            background: #e8f5ee;
            color: #198754;
        }

        .call-notif-panel .notification-icon.is-danger {
            background: #fdecec;
            color: #dc3545;
        }

        .call-notif-panel .notification-icon.is-info {
            background: #eef5ff;
            color: #0d6efd;
        }

        .call-notif-panel .notification-title {
            color: #0f172a;
            font-size: 12.5px;
            font-weight: 700;
            line-height: 1.25;
        }

        .call-notif-panel .notification-message {
            color: #475569;
            font-size: 12px;
            line-height: 1.35;
        }

        .payment-alert-backdrop {
            position: fixed;
            inset: 0;
            z-index: 1088;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px;
            background: rgba(15, 23, 42, 0.36);
            backdrop-filter: blur(2px);
        }

        .payment-alert-card {
            width: min(460px, 100%);
            overflow: hidden;
            border: 1px solid rgba(25, 135, 84, 0.18);
            border-radius: 8px;
            background: #fff;
            box-shadow: 0 24px 70px rgba(15, 23, 42, 0.28);
            animation: payment-alert-in 180ms ease-out;
        }

        .payment-alert-head {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 18px 18px 14px;
            border-bottom: 1px solid rgba(15, 23, 42, 0.08);
        }

        .payment-alert-icon {
            width: 42px;
            height: 42px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            background: #e8f5ee;
            color: #198754;
            font-size: 22px;
        }

        .payment-alert-title {
            margin: 0;
            color: #0f172a;
            font-size: 17px;
            font-weight: 800;
            line-height: 1.2;
        }

        .payment-alert-subtitle {
            margin: 4px 0 0;
            color: #64748b;
            font-size: 12.5px;
            line-height: 1.35;
        }

        .payment-alert-close {
            margin-left: auto;
            border: 0;
            background: transparent;
            color: #64748b;
            font-size: 20px;
            line-height: 1;
        }

        .payment-alert-body {
            display: grid;
            gap: 10px;
            padding: 16px 18px;
        }

        .payment-alert-reference,
        .payment-alert-metric {
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 8px;
            background: #f8fafc;
            padding: 10px 12px;
        }

        .payment-alert-reference {
            border-color: rgba(25, 135, 84, 0.22);
            background: #f2fbf6;
        }

        .payment-alert-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .payment-alert-label {
            display: block;
            color: #64748b;
            font-size: 10.5px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .payment-alert-value {
            display: block;
            margin-top: 4px;
            color: #0f172a;
            font-size: 14px;
            font-weight: 800;
            line-height: 1.25;
            overflow-wrap: anywhere;
        }

        .payment-alert-footer {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            padding: 12px 18px 18px;
        }

        @keyframes payment-alert-in {
            from {
                opacity: 0;
                transform: translateY(8px) scale(0.98);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        @media (max-width: 575.98px) {
            .payment-alert-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (min-width: 1400px) {
            .permission-section .col-xl-3 {
                width: 20%;
            }
        }

        @media (max-width: 767.98px) {
            .permission-group-row {
                grid-template-columns: 1fr;
                gap: 4px;
            }

            .permission-group-title {
                border-right: 0;
                border-bottom: 1px solid rgba(15, 23, 42, 0.08);
                min-height: auto;
            }

            .permission-grid {
                grid-template-columns: 1fr;
            }

            .role-permission-master-summary {
                grid-template-columns: 1fr;
            }

            .permission-section-heading {
                align-items: stretch;
                flex-direction: column;
            }

            .permission-section-actions {
                justify-content: flex-end;
            }

            .permission-config-card,
            .permission-config-actions {
                align-items: stretch;
                flex-direction: column;
            }

            .permission-config-actions,
            .permission-config-actions .btn {
                width: 100%;
            }

            .permission-config-status {
                justify-content: center;
                width: 100%;
            }
        }

    </style>

    <script src="/admin/js/jquery-3.7.1.min.js"></script>

</head>

<body>

    @include('layout.partials.global-loader')
    @php
        $canViewMainDashboard = @user_can_view_dashboard('dashboard');
        $canViewInventoryDashboard = @user_can_view_dashboard('inventory_dashboard');
        /*
        $canViewServiceDashboard = user_can_view_dashboard('service_dashboard');
        */
        $hasSalesModule = user_can([
            'leads.view',
            'sales.leads',
            'sales.leads.add',
            'sales.quotes',
            'sales.quotes.requested',
            'sales.quotes.generated',
            'sales.pi',
            'sales.pi.requested',
            'sales.pi.generated',
        ]);
        $hasStaffModule = user_can([
            'staff.vp',
            'staff.coordinator',
            'staff.sales_team',
            'staff.inventory_staff',
            'staff.designations',
            'staff.office_team',
        ]);
        $hasMastersModule = user_can([
            'masters.customers',
            'masters.partner_management',
            'masters.general',
            'masters.product_master',
            'masters.vendor',
            'masters.vehicle',
            'masters.warehouse',
            'masters.company_settings',
            'masters.settings',
            'masters.service_masters',
        ]);
        /*
        $hasServicesModule =
            $canViewServiceDashboard || user_can(['services.checklist', 'services.management', 'services.expense']);
        */
        $canUseAttendance = user_can('employee.attendance');
        $canUseLocationTracking = user_can('employee.location_tracking');
        $hasEmployeeModule = $canUseAttendance || $canUseLocationTracking;
        $hasInventoryModule =
            $canViewInventoryDashboard ||
            user_can('orders.view') ||
            user_can([
                'inventory.po.generate',
                'inventory.po.pending',
                'inventory.po.generated',
                'inventory.po.purchases',
                'inventory.po.mrn',
                'inventory.po.partial',
                'inventory.po.complete',
                'inventory.po.mrn_product_wise',
                'inventory.purchase_return.add',
                'inventory.purchase_return.challan',
                'inventory.orders.new',
                'inventory.orders.pending',
                'inventory.orders.completed',
                'inventory.orders.cancelled',
                'inventory.pick_ticket.view',
                'inventory.sale_return',
                'inventory.current_stock',
                'inventory.warehouses',
                'inventory.stock_ledger',
                'inventory.stock_audit',
                'inventory.transfer',
                'inventory.challans',
                'inventory.generate_po',
                'inventory.pending_approval',
                'inventory.generated_po',
                'inventory.purchase_mrn',
                'inventory.purchase_return',
                'sales.orders',
                'sales.sale_return',
            ]);
        $canManageCustomers = user_can('masters.customers');
        $canManagePartners = user_can('masters.partner_management');
        $canManageGeneralMasters = user_can('masters.general');
        $canManageProductMasters = user_can('masters.product_master');
        $canManageVendor = user_can('masters.vendor');
        $canManageVehicle = user_can('masters.vehicle');
        $canManageWarehouse = user_can('masters.warehouse');
        $canManageCompanySettings = user_can('masters.company_settings');
        $canManageSettings = user_can('masters.settings');
        $canManageServiceMasters = user_can('masters.service_masters');
        $canViewCrmDashboard = user_can('dashboard.view');
        $canOpenIvrDashboard = user_can('dashboard.ivr');
        $canOpenSupportDashboard = user_can('dashboard.support');
        $canOpenShopifyDashboard = user_can('dashboard.shopify');
        $canOpenShiprocketDashboard = user_can('dashboard.shiprocket');
        $canOpenInventoryDashboard = user_can('dashboard.inventory');
        $canViewLeads = user_can('leads.view');
        $canCreateLeads = user_can('leads.create');
        $canViewIvrLeads = user_can(['leads.ivr.view', 'leads.view']);
        $canViewSupport = user_can(['support.view']);
        $canManageSupportStaff = user_can('support.staff.manage');
        $canViewShopifyLeads = user_can(['leads.shopify.view', 'leads.view']);
        $canManageLeadStatuses = user_can('masters.lead_statuses');
        $canViewOrders = user_can('orders.view');
        $canVerifyOrders = user_can('orders.verify');
        $canViewShipments = user_can('shipments.view');
        $canManageShipments = user_can('shipments.manage');
        $canViewNotifications = user_can('notifications.view');
        $canManageIntegrations = user_can('settings.integrations');
        $canViewRbac = user_can(['users.view', 'roles.view', 'permissions.view']);
        $canViewProducts = $canViewOrders || $canManageIntegrations;
        $canViewCustomers = $canViewOrders || $canViewLeads;
        $hasCrmMastersMenu = $canManageLeadStatuses || $canManageCompanySettings || $canViewProducts || $canViewRbac || $canViewCustomers || $canManageIntegrations || $canManageVendor || $canManageWarehouse;
        $hasCrmIntegrationsMenu = $canManageIntegrations || $canViewNotifications;
        $leadStatuses = $leadStatuses ?? collect();
    @endphp
    @php
        $profileImage = $profileImage ?? asset('admin/images/avator1.jpg');
        $profileName = $profileName ?? 'User';
        $profileRole = $profileRole ?? 'User';
        $attendanceButtonLabel = $attendanceButtonLabel ?? 'Start Day';
        $attendanceButtonType = $attendanceButtonType ?? 'day_start';
        $attendanceButtonDisabled = $attendanceButtonDisabled ?? false;
        $sidebarSections = [
            [
                'key' => 'all',
                'label' => 'All',
                'icon' => 'ti ti-layout-grid',
                'enabled' => true,
                'show_in_header' => false,
            ],
            // [
            //     'key' => 'sales',
            //     'label' => 'Sales Panel',
            //     'short_label' => 'Sales',
            //     'icon' => 'ti ti-shopping-cart-check',
            //     'enabled' => true,
            //     'show_in_header' => true,
            // ],
            [
                'key' => 'ecommerce',
                'label' => 'IVR Calling',
                'short_label' => 'E-com',
                'icon' => 'ti ti-headset',
                'url' => route('ivr.dashboard'),
                'enabled' => $canOpenIvrDashboard,
                'show_in_header' => true,
            ],
            [
                'key' => 'orders',
                'label' => 'Shopify orders',
                'short_label' => 'orders',
                'icon' => 'ti ti-shopping-cart-check',
                'url' => route('shopify.dashboard'),
                'enabled' => $canOpenShopifyDashboard,
                'show_in_header' => true,
            ],
            [
                'key' => 'shiprocket',
                'label' => 'Shiprocket',
                'icon' => 'ti ti-truck-delivery',
                'url' => route('erp.shiprocket.segment', 'overview'),
                'enabled' => $canOpenShiprocketDashboard,
                'show_in_header' => true,
            ],
            [
                'key' => 'inventory',
                'label' => 'Inventory',
                'icon' => 'ti ti-building-warehouse',
                'url' => route('erp.inventory.index', 'dashboard'),
                'enabled' => $canOpenInventoryDashboard,
                'show_in_header' => true,
            ],
             [
                'key' => 'support',
                'label' => 'Support',
                'icon' => 'ti ti-lifebuoy',
                'url' => route('support.index'),
                'enabled' => $canOpenSupportDashboard,
                'show_in_header' => true,
            ],
            // [
            //     'key' => 'integrations',
            //     'label' => 'Integrations',
            //     'short_label' => 'ERP',
            //     'icon' => 'ti ti-plug-connected',
            //     'enabled' => true,
            //     'show_in_header' => true,
            // ],
        ];
        $sidebarSections = array_values(array_filter($sidebarSections, fn ($section) => $section['enabled'] ?? true));
        $headerSections = array_values(array_filter($sidebarSections, fn ($section) => $section['show_in_header'] ?? false));
        $currentDashboardSection = match (true) {
            request()->routeIs('ivr.dashboard') && $canOpenIvrDashboard => 'ecommerce',
            request()->routeIs('support.index', 'support.segment', 'support.show', 'support.staff.index') && $canOpenSupportDashboard => 'support',
            request()->routeIs('shopify.dashboard') && $canOpenShopifyDashboard => 'orders',
            request()->routeIs('sales.*') && $canViewOrders => 'orders',
            request()->routeIs('erp.shiprocket.segment') && $canOpenShiprocketDashboard => 'shiprocket',
            request()->routeIs('erp.inventory.index') && $canOpenInventoryDashboard => 'inventory',
            default => null,
        };
        $allowedSectionKeys = collect($sidebarSections)->pluck('key')->all();
        $savedDashboardSection = auth()->user()?->active_section;
        $effectiveDashboardSection = in_array($currentDashboardSection, $allowedSectionKeys, true)
            ? $currentDashboardSection
            : (in_array($savedDashboardSection, $allowedSectionKeys, true) ? $savedDashboardSection : ($headerSections[0]['key'] ?? 'all'));
        $firstAllowedRoute = match (true) {
            $canViewSupport => route('support.segment', 'all'),
            $canViewIvrLeads => route('ecommerce.calling-queue'),
            $canViewOrders => route('sales.confirmed-orders'),
            $canViewShipments => route('erp.shiprocket.segment', 'processing'),
            user_can(['inventory.current_stock', 'inventory.stock_ledger']) => route('erp.inventory.index', 'current-stock'),
            $canUseAttendance => route('attendance'),
            $canViewNotifications => route('notifications.index'),
            $canManageIntegrations => route('settings.integrations'),
            $canViewCustomers => route('customers'),
            $canViewProducts => route('products'),
            user_can('payments.view') => route('erp.payments'),
            user_can('packing.view') => route('erp.packing'),
            user_can('reports.view') => route('erp.reports'),
            user_can('logs.view') => route('erp.logs'),
            $canViewRbac => route('erp.rbac.index'),
            default => route('profile'),
        };
        $dashboardRoute = match($effectiveDashboardSection) {
            'ecommerce' => route('ivr.dashboard'),
            'support' => route('support.segment', 'all'),
            'orders' => route('shopify.dashboard'),
            'shiprocket' => route('erp.shiprocket.segment', 'overview'),
            'inventory' => route('erp.inventory.index', 'dashboard'),
            default => $firstAllowedRoute,
        };
    @endphp
    <!-- Main Wrapper -->
    <div class="main-wrapper">

        <!-- Header -->
        <div class="header">
            <div class="main-header">

                <!-- Logo -->
                <div class="header-left active">
                    <a href="/" class="logo logo-normal">
                        <img src="/admin/images/logo.webp" alt="Img" style="height: 45px; width: 45px;">
                    </a>
                    <a href="/" class="logo logo-white">
                        <img src="/admin/images/logo-white.svg" alt="Img">
                    </a>
                    <a href="/" class="logo-small">
                        <img src="/admin/images/logo.webp" alt="Img" class="company-sidebar-icon">
                    </a>
                    <a href="/" class="logo-small-white">
                        <img src="/admin/images/logo.webp" alt="Img" class="company-sidebar-icon">
                    </a>
                </div>
                <!-- /Logo -->

                <a id="mobile_btn" class="mobile_btn" href="#sidebar">
                    <span class="bar-icon">
                        <span></span>
                        <span></span>
                        <span></span>
                    </span>
                </a>

                <!-- Header Menu -->
                <ul class="nav user-menu ps-3">
                    <div class="d-flex align-items-center gap-2 flex-grow-1">
                        <!-- Left Buttons -->
                        <div class="d-flex gap-2 flex-wrap">
                            @foreach ($headerSections as $section)
                                <li class="nav-item">
                                    <a href="{{ $section['url'] }}"
                                        class="btn btn-sm btn-primary section-btn d-inline-flex align-items-center gap-1 {{ $currentDashboardSection === $section['key'] ? 'active' : '' }}">
                                        <i class="{{ $section['icon'] }}"></i>{{ $section['label'] }}
                                    </a>
                                </li>
                            @endforeach
                        </div>
                        <!-- Right Buttons -->
                        <div class="d-flex gap-2 ms-auto">


                        </div>
                    </div>
                    <!-- /Search -->

                    <!-- Select Store -->
                    <li class="nav-item dropdown has-arrow main-drop select-store-dropdown">

                    </li>
                    <!-- /Select Store -->

                    <!-- Add New - Default/All Sections -->
                    @if ($canUseAttendance && $breakButtonVisible)
                        <li class="nav-item">
                            <form action="{{ route('attendance.break') }}" method="POST"
                                class="d-inline" id="attendanceBreakForm">
                                @csrf
                                <input type="hidden" name="action" value="{{ $breakButtonAction }}">
                                <input type="hidden" name="latitude" class="attendanceBreakLatitude">
                                <input type="hidden" name="longitude" class="attendanceBreakLongitude">
                                <input type="hidden" name="accuracy" class="attendanceBreakAccuracy">
                                <input type="hidden" name="location_name" value="Browser Geolocation">
                                <button type="button"
                                    class="btn btn-sm btn-outline-warning d-inline-flex align-items-center gap-1"
                                    id="attendanceBreakBtn" data-idle-label="{{ $breakButtonLabel }}">
                                    <i class="ti ti-coffee"></i>{{ $breakButtonLabel }}
                                </button>
                            </form>
                        </li>
                    @endif
                    @if ($canUseAttendance)
                        <li class="nav-item">
                            <form action="{{ route('attendance.punch') }}" method="POST"
                                class="d-inline attendance-punch-form" id="attendancePunchForm">
                                @csrf
                                <input type="hidden" name="type" value="{{ $attendanceButtonType }}">
                                <input type="hidden" name="latitude" class="attendanceLatitude">
                                <input type="hidden" name="longitude" class="attendanceLongitude">
                                <input type="hidden" name="accuracy" class="attendanceAccuracy">
                                <input type="hidden" name="source" value="crm">
                                <input type="hidden" name="location_name" class="attendanceLocationName"
                                    value="Browser Geolocation">
                                <input type="hidden" name="photo" class="attendancePhotoInput">
                                <button type="button"
                                    class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                                    data-bs-toggle="modal" data-bs-target="#attendancePunchModal"
                                    {{ $attendanceButtonDisabled ? 'disabled' : '' }}>
                                    <i class="ti ti-circle-plus"></i>{{ $attendanceButtonLabel }}
                                </button>
                            </form>
                        </li>
                    @endif
                    @if ($hasCrmMastersMenu)
                    <li class="nav-item dropdown link-nav" data-section="all ecommerce sales orders shiprocket inventory">
                        <a href="javascript:void(0);"
                            class="btn btn-success btn-md d-inline-flex align-items-center gap-1"
                            data-bs-toggle="dropdown" data-bs-auto-close="outside">
                            <i class="ti ti-bolt"></i>
                            Masters
                        </a>
                        <div class="dropdown-menu dropdown-xl dropdown-menu-center staff-management-menu">
                            <div class="row g-3">
                                <div class="col-lg-6">
                                    <div class="staff-menu-group">
                                        <div class="staff-menu-group-title">
                                            {{-- <i class="ti ti-file-plus"></i> --}}
                                        </div>
                                        <div class="staff-menu-grid">
                                            @if ($canManageLeadStatuses)
                                            <a href="{{ route('masters.lead-statuses.index') }}" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-cash"></i></span>
                                                <span><p>Lead Status</p></span>
                                            </a>
                                            @endif
                                            @if ($canManageCompanySettings)
                                            <a href="{{ route('masters.company-settings.edit') }}" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-building-store"></i></span>
                                                <span><p>Company Setting</p></span>
                                            </a>
                                            @endif
                                            @if ($canViewProducts)
                                            <a href="{{ route('products') }}" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-clock-dollar"></i></span>
                                                <span><p>Products</p></span>
                                            </a>
                                            @endif
                                            @if ($canManageVendor)
                                            <a href="{{ route('erp.vendors.index') }}" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-truck-delivery"></i></span>
                                                <span><p>Vendor</p></span>
                                            </a>
                                            @endif
                                            @if ($canManageWarehouse)
                                            <a href="{{ route('erp.warehouses.index') }}" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-building-warehouse"></i></span>
                                                <span><p>Warehouse</p></span>
                                            </a>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="staff-menu-group">
                                        <div class="staff-menu-group-title">
                                            {{-- <i class="ti ti-bell-ringing"></i> --}}
                                        </div>
                                        <div class="staff-menu-grid">
                                            @if ($canViewRbac)
                                            <a href="{{ route('erp.rbac.index') }}" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-message-2-share"></i></span>
                                                <span><p>User management</p></span>
                                            </a>
                                            @endif
                                            @if ($canViewCustomers)
                                            <a href="{{ route('customers') }}" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-users"></i></span>
                                                <span><p>Customers</p></span>
                                            </a>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                @if ($canManageIntegrations)
                                 <div class="col-lg-6">
                                    <div class="staff-menu-group">
                                        <div class="staff-menu-group-title">
                                            {{-- <i class="ti ti-bell-ringing"></i> --}}
                                        </div>
                                        <div class="staff-menu-grid">
                                            <a href="{{ route('settings.integrations') }}" class="staff-menu-link">
                                                <span class="link-icon"> <i class="ti ti-plug-connected me-1"></i></span>
                                                <span><p>Integration Settings</p></span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                @endif
                            </div>
                        </div>
                    </li>
                    @endif
                    @if ($hasCrmIntegrationsMenu)
                    <li class="nav-item dropdown link-nav" data-section="integrations">
                        <a href="javascript:void(0);"
                            class="btn btn-danger btn-md d-inline-flex align-items-center gap-1"
                            data-bs-toggle="dropdown" data-bs-auto-close="outside">
                            <i class="ti ti-plug"></i>
                            ERP Links
                        </a>
                            <div class="dropdown-menu dropdown-xl dropdown-menu-center">
                                <div class="row g-2">
                                    @if ($canManageIntegrations)
                                    <div class="col">
                                        <a href="{{ route('integrations.shopify') }}" class="link-item">
                                            <span class="link-icon"><i class="ti ti-brand-shopify"></i></span>
                                            <p>Shopify</p>
                                        </a>
                                    </div>
                                    <div class="col">
                                        <a href="{{ route('integrations.payment-gateway') }}" class="link-item">
                                            <span class="link-icon"><i class="ti ti-credit-card"></i></span>
                                            <p>Payment Gateway</p>
                                        </a>
                                    </div>
                                    @endif
                                    @if ($canManageIntegrations)
                                    <div class="col">
                                        <a href="{{ route('settings.integrations') }}" class="link-item">
                                            <span class="link-icon"><i class="ti ti-settings"></i></span>
                                            <p>Settings</p>
                                        </a>
                                    </div>
                                    @endif
                                    @if ($canViewNotifications)
                                    <div class="col">
                                        <a href="{{ route('notifications.index') }}" class="link-item">
                                            <span class="link-icon"><i class="ti ti-bell"></i></span>
                                            <p>Notifications</p>
                                        </a>
                                    </div>
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endif


                    <!-- Flag -->


                    </li>
                    <!-- /Flag -->

                    <li class="nav-item dropdown has-arrow main-drop" id="callNotificationsDropdown">
                        <a href="javascript:void(0);" class="nav-link position-relative" data-bs-toggle="dropdown" data-bs-auto-close="outside">
                            <i class="ti ti-bell"></i>
                            <span class="badge bg-danger rounded-pill position-absolute call-notif-badge d-none" style="top: 2px; right: 2px; font-size: 10px;">0</span>
                        </a>
                        <div class="dropdown-menu dropdown-menu-end call-notif-panel" style="width: 340px; max-height: 420px; overflow-y: auto; padding: 0;">
                            <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                                <span class="fw-semibold">Notifications</span>
                                <a href="javascript:void(0);" class="small call-notif-mark-all">Mark all read</a>
                            </div>
                            <div class="call-notif-list list-group list-group-flush">
                                <div class="text-center text-muted small py-3 call-notif-empty">No notifications yet</div>
                            </div>
                        </div>
                    </li>
                    <li class="nav-item nav-item-box">
                        <a href="javascript:void(0);" id="btnFullscreen">
                            <i class="ti ti-maximize"></i>
                        </a>
                    </li>

                    <li class="nav-item dropdown has-arrow main-drop profile-nav">
                        <a href="javascript:void(0);" class="nav-link userset" data-bs-toggle="dropdown">
                            <span class="user-info p-0">
                                <span class="user-letter">
                                    <img src="{{ $profileImage }}" alt="Img" class="img-fluid">
                                </span>
                            </span>
                        </a>
                        <div class="dropdown-menu menu-drop-user">
                            <div class="profileset d-flex align-items-center">
                                <span class="user-img me-2">
                                    <img src="{{ $profileImage }}" alt="Img">
                                </span>
                                <div>
                                    <h6 class="fw-medium">{{ $profileName }}</h6>
                                    <p>{{ $profileRole }}</p>
                                </div>
                            </div>
                            <a class="dropdown-item" href="{{ route('profile') }}"><i
                                    class="ti ti-user-circle me-2"></i>MyProfile</a>
                            <hr class="my-2">
                            <a class="dropdown-item logout" href="{{ route('logout') }}"><i
                                    class="ti ti-logout me-2"></i>Logout</a>
                        </div>
                    </li>
                </ul>
                <!-- /Header Menu -->

                <!-- Mobile Menu -->
                <div class="dropdown mobile-user-menu">
                    <a href="javascript:void(0);" class="nav-link dropdown-toggle" data-bs-toggle="dropdown"
                        aria-expanded="false"><i class="fa fa-ellipsis-v"></i></a>
                    <div class="dropdown-menu dropdown-menu-right">
                        <a class="dropdown-item" href="{{ route('profile') }}">My Profile</a>
                        <a class="dropdown-item" href="{{ route('settings') }}">Settings</a>
                        <a class="dropdown-item" href="{{ route('logout') }}"
                            onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                            Logout
                        </a>
                    </div>
                </div>
                <!-- /Mobile Menu -->
            </div>
        </div>
        <!-- /Header -->

        <!-- Sidebar -->
        <div class="sidebar" id="sidebar">
            <!-- Logo -->
            <div class="sidebar-logo">
                <a href="/" class="logo logo-normal">
                    <img src="/admin/images/logo.png" alt="Img" style="height: 45px; width: 45px;">
                </a>
                <a href="/" class="logo logo-white">
                    <img src="/admin/images/logo.png" alt="Img">
                </a>
                <a href="/" class="logo-small">
                    <img src="/admin/images/logo.png" alt="Img" class="company-sidebar-icon">
                </a>
                <a href="/" class="logo-small-white">
                    <img src="/admin/images/logo.png" alt="Img" class="company-sidebar-icon">
                </a>
                <a id="toggle_btn" href="javascript:void(0);">
                    <i data-feather="chevrons-left" class="feather-16"></i>
                </a>
            </div>
            <!-- /Logo -->
            <div class="modern-profile p-3 pb-0">
                <div class="text-center rounded bg-light p-3 mb-4 user-profile">
                    <div class="avatar avatar-lg online mb-3">
                        <img src="/admin/images/customer15.jpg" alt="Img" class="img-fluid rounded-circle">
                    </div>
                    <h6 class="fs-14 fw-bold mb-1">Adrian Herman</h6>
                    <p class="fs-12 mb-0">System Admin</p>
                </div>
                <div class="sidebar-nav mb-3">
                    <ul class="nav nav-tabs nav-tabs-solid nav-tabs-rounded bg-transparent sidebar-section-tabs"
                        role="tablist">
                        @foreach ($sidebarSections as $section)
                            <li class="nav-item" role="presentation">
                                <a class="nav-link border-0 sidebar-section-tab section-control d-inline-flex align-items-center gap-1"
                                    href="javascript:void(0);"
                                    data-section="{{ $section['key'] }}"
                                    role="tab"
                                    aria-selected="false">
                                    <i class="{{ $section['icon'] }}"></i>{{ $section['short_label'] ?? $section['label'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <div class="sidebar-header p-3 pb-0 pt-2">
                <div class="text-center rounded bg-light p-2 mb-4 sidebar-profile d-flex align-items-center">
                    <div class="avatar avatar-md onlin">
                        <img src="/admin/images/customer15.jpg" alt="Img" class="img-fluid rounded-circle">
                    </div>
                    <div class="text-start sidebar-profile-info ms-2">
                        <h6 class="fs-14 fw-bold mb-1">Adrian Herman</h6>
                        <p class="fs-12">System Admin</p>
                    </div>
                </div>
                <div class="d-flex align-items-center justify-content-between menu-item mb-3">
                    <div>
                        <a href="/" class="btn btn-sm btn-icon bg-light">
                            <i class="ti ti-layout-grid-remove"></i>
                        </a>
                    </div>
                    <div>
                        <a href="chat.html" class="btn btn-sm btn-icon bg-light">
                            <i class="ti ti-brand-hipchat"></i>
                        </a>
                    </div>
                    <div>
                        <a href="email.html" class="btn btn-sm btn-icon bg-light position-relative">
                            <i class="ti ti-message"></i>
                        </a>
                    </div>
                    <div class="notification-item">
                        <a href="activities.html" class="btn btn-sm btn-icon bg-light position-relative">
                            <i class="ti ti-bell"></i>
                            <span class="notification-status-dot"></span>
                        </a>
                    </div>
                    <div class="me-0">
                        <a href="general-settings.html" class="btn btn-sm btn-icon bg-light">
                            <i class="ti ti-settings"></i>
                        </a>
                    </div>
                </div>
            </div>
            <div class="sidebar-inner slimscroll">
                <div id="sidebar-menu" class="sidebar-menu">
                    <ul>
                        <li class="submenu-open">
                            <h6 class="submenu-hdr">Main</h6>
                            <ul>
                                <li class="active" data-section="all sales ecommerce shiprocket inventory integrations">
                                    <a href="{{ $dashboardRoute }}">
                                        <i class="ti ti-layout-grid fs-16 me-2"></i>
                                        <span>Dashboard</span>
                                    </a>
                                </li>
                                {{-- <li class="submenu mt-2" data-section="sales">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-building-store fs-16 me-2"></i><span>ERP Control</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="{{ route('erp.dashboard') }}">ERP Dashboard</a></li>
                                        <li><a href="{{ route('erp.orders.segment', 'all-orders') }}">All Orders</a></li>
                                        <li><a href="{{ route('erp.orders.segment', 'shopify-orders') }}">Shopify Orders</a></li>
                                        <li><a href="{{ route('erp.orders.segment', 'manual-orders') }}">Manual Orders</a></li>
                                        <li><a href="{{ route('erp.orders.segment', 'paid-orders') }}">Paid Orders</a></li>
                                        <li><a href="{{ route('erp.orders.segment', 'unpaid-orders') }}">Unpaid Orders</a></li>
                                        <li><a href="{{ route('erp.orders.segment', 'abandoned-orders') }}">Abandoned Orders</a></li>
                                        <li><a href="{{ route('erp.calling') }}">Calling Team</a></li>
                                        <li><a href="{{ route('erp.packing') }}">Packing</a></li>
                                        <li><a href="{{ route('erp.shiprocket.segment', 'shipments') }}">Shiprocket</a></li>
                                        <li><a href="{{ route('erp.payments') }}">Payments</a></li>
                                        <li><a href="{{ route('products') }}">Products</a></li>
                                        <li><a href="{{ route('erp.reports') }}">Reports</a></li>
                                        <li><a href="{{ route('erp.rbac.index') }}">Roles & Permissions</a></li>
                                        <li><a href="{{ route('erp.settings') }}">Settings</a></li>
                                        <li><a href="{{ route('erp.logs') }}">Logs</a></li>
                                    </ul>
                                </li> --}}
                                @if ($canViewLeads)
                                <li class="submenu mt-2" data-section="sales">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-shopping-cart-check fs-16 me-2"></i><span>Sales Panel</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="{{ route('leads.segment', 'new') }}">New Leads</a></li>
                                        <li><a href="{{ route('leads.segment', 'assigned') }}">Assigned Leads</a></li>
                                        <li><a href="{{ route('leads.segment', 'follow-ups') }}">Follow-ups</a></li>
                                        <li><a href="{{ route('leads.segment', 'payment-pending') }}">Payment Pending Leads</a></li>
                                        @if ($canViewIvrLeads)
                                        <li><a href="{{ route('leads.segment', 'ivr') }}">IVR Leads</a></li>
                                        @endif
                                        @if ($canViewShopifyLeads)
                                        <li><a href="{{ route('leads.segment', 'shopify') }}">Shopify Leads</a></li>
                                        @endif
                                        <li><a href="{{ route('leads.segment', 'converted') }}">Converted Leads</a></li>
                                        <li><a href="{{ route('leads.segment', 'rejected-cancelled') }}">Rejected / Cancelled Leads</a></li>
                                        <li><a href="{{ route('leads.index') }}">All Leads</a></li>
                                    </ul>
                                </li>
                                @endif
                                @if ($canViewOrders)
                                <li class="submenu" data-section="sales">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-users fs-16 me-2"></i><span>Order Staff</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="{{ route('erp.orders.segment', 'assigned-orders') }}">Assigned Orders Dashboard</a></li>
                                        <li><a href="{{ route('erp.orders.segment', 'paid-orders') }}">Converted Orders</a></li>
                                        <li><a href="{{ route('erp.orders.segment', 'unpaid-orders') }}">Payment Pending Orders</a></li>
                                        <li><a href="{{ route('erp.orders.segment', 'abandoned-orders') }}">Follow-up Queue</a></li>
                                    </ul>
                                </li>
                                @endif
                                {{-- <li class="submenu mt-2" data-section="masters">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-adjustments fs-16 me-2"></i><span>Masters</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="{{ route('masters.lead-statuses.index') }}">Lead Status</a></li>
                                    </ul>
                                </li> --}}
                                @if ($canViewIvrLeads)
                                <li class="submenu" data-section="ecommerce">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-headset fs-16 me-2"></i><span>IVR Calling</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a class="{{ request()->routeIs('ecommerce.calling-queue') ? 'active' : '' }}" href="{{ route('ecommerce.calling-queue', array_filter(['assigned_to' => request()->query('assigned_to')])) }}">Calls Workspace</a></li>
                                    </ul>
                                </li>
                                @endif
                                @if ($canViewSupport)
                                <li class="submenu" data-section="support">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-lifebuoy fs-16 me-2"></i><span>Support</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="{{ route('support.segment', 'all') }}">Support Tickets</a></li>
                                        {{-- <li><a href="{{ route('support.segment', 'open') }}">Open Tickets</a></li>
                                        <li><a href="{{ route('support.segment', 'in-progress') }}">In Progress</a></li>
                                        <li><a href="{{ route('support.segment', 'follow-ups') }}">Follow-ups</a></li>
                                        <li><a href="{{ route('support.segment', 'resolved') }}">Resolved</a></li> --}}
                                        @if ($canManageSupportStaff)
                                        <li><a href="{{ route('support.staff.index') }}">Support Staff</a></li>
                                        @endif
                                    </ul>
                                </li>
                                @endif
                                @if ($canViewOrders)
                                <li class="submenu" data-section="orders">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-headset fs-16 me-2"></i><span>Orders</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="{{ \Illuminate\Support\Facades\Route::has('sales.confirmed-orders') ? route('sales.confirmed-orders') : route('erp.orders.segment', 'confirmed-orders') }}">Confirmed Orders</a></li>
                                        <li><a href="{{ \Illuminate\Support\Facades\Route::has('sales.abandoned-only') ? route('sales.abandoned-only') : route('erp.orders.segment', 'abandoned-only') }}">Abandoned Orders</a></li>
                                        <li><a href="{{ \Illuminate\Support\Facades\Route::has('sales.cod-orders') ? route('sales.cod-orders') : route('erp.orders.segment', 'cod-orders') }}">COD Orders</a></li>
                                        <li><a href="{{ \Illuminate\Support\Facades\Route::has('sales.customer-rejected') ? route('sales.customer-rejected') : route('erp.orders.segment', 'customer-rejected') }}">Rejected By Customer</a></li>
                                        <li><a href="{{ \Illuminate\Support\Facades\Route::has('sales.cancelled-with-remarks') ? route('sales.cancelled-with-remarks') : route('erp.orders.segment', 'cancelled-with-remarks') }}">Cancelled With Remarks</a></li>
                                    </ul>
                                </li>
                                @endif
                                @if ($canViewShipments)
                                <li class="submenu" data-section="shiprocket">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-truck-delivery fs-16 me-2"></i><span>Shiprocket</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="{{ route('erp.shiprocket.segment', 'orders') }}">Orders</a></li>
                                    </ul>
                                </li>
                                @endif
                                 @if ($hasInventoryModule)
                                <li class="submenu" data-section="inventory">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-device-laptop fs-16 me-2"></i><span>Purchase Order</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        @if (user_can('inventory.po.generate'))
                                        <li><a href="{{ route('erp.purchase-orders.index', 'generate') }}">Generate PO</a></li>
                                        @endif
                                        @if (user_can('inventory.po.pending'))
                                        <li><a href="{{ route('erp.purchase-orders.index', 'pending') }}">Pending Approval</a></li>
                                        @endif
                                        @if (user_can('inventory.po.generated'))
                                        <li><a href="{{ route('erp.purchase-orders.index', 'generated') }}">Generating PO</a></li>
                                        @endif
                                        @if (user_can('inventory.po.purchases'))
                                        <li><a href="{{ route('erp.purchase-orders.index', 'purchases') }}">Purchases</a></li>
                                        @endif
                                        @if (user_can('inventory.po.mrn'))
                                        <li><a href="{{ route('erp.mrn.index') }}">MRN</a></li>
                                        @endif
                                        {{-- @if (user_can('inventory.po.partial'))
                                        <li><a href="{{ route('erp.purchase-orders.index', 'partial') }}">Partial Approved</a></li>
                                        @endif
                                        @if (user_can('inventory.po.complete'))
                                        <li><a href="{{ route('erp.purchase-orders.index', 'complete') }}">Full Approved</a></li>
                                        @endif --}}
                                        @if (user_can('inventory.po.mrn_product_wise'))
                                        <li><a href="{{ route('erp.mrn.product-wise') }}">MRN Product Wise</a></li>
                                        @endif
                                    </ul>
                                </li>
                                @endif
                                @if ($hasInventoryModule && (user_can('inventory.purchase_return.add') || user_can('inventory.purchase_return.challan')))
                                <li class="submenu" data-section="inventory">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-calendar fs-16 me-2"></i><span>Purchase Return</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        @if (user_can('inventory.purchase_return.add'))
                                        <li><a href="{{ route('erp.purchase-returns.create') }}">Add Purchase Return</a></li>
                                        @endif
                                        @if (user_can('inventory.purchase_return.challan'))
                                        <li><a href="{{ route('erp.purchase-returns.index') }}">Return Challan</a></li>
                                        @endif
                                    </ul>
                                </li>
                                @endif
                                @if ($hasInventoryModule)
                                <li class="submenu" data-section="inventory">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-building-warehouse fs-16 me-2"></i><span>Inventory</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="{{ route('erp.inventory.index', 'current-stock') }}">Current Stock</a></li>
                                        <li><a href="{{ route('erp.inventory.index', 'warehouses') }}">Warehouses</a></li>
                                        <li><a href="{{ route('erp.inventory.index', 'stock-activity') }}">Stock Activity</a></li>
                                        <li><a href="{{ route('erp.inventory.index', 'stock-audit') }}">Stock Audit</a></li>
                                    </ul>
                                </li>
                                @endif
                                @if ($hasCrmIntegrationsMenu)
                                <li class="submenu" data-section="integrations">
                                    <a href="javascript:void(0);"><i
                                            class="ti ti-plug-connected fs-16 me-2"></i><span>Hitayu ERP Links</span><span
                                            class="menu-arrow"></span></a>
                                    <ul>
                                        @if ($canManageIntegrations)
                                        <li><a href="{{ route('integrations.shopify') }}">Shopify</a></li>
                                        <li><a href="{{ route('integrations.payment-gateway') }}">Payment Gateway</a></li>
                                        @endif
                                        @if ($canViewNotifications)
                                        <li><a href="{{ route('notifications.index') }}">Notifications</a></li>
                                        @endif
                                        @if ($canManageIntegrations)
                                        <li><a href="{{ route('settings.integrations') }}">Integration Settings</a></li>
                                        @endif
                                    </ul>
                                </li>
                                @endif
                                @if ($canUseAttendance)
                                <li data-section="all sales ecommerce shiprocket inventory integrations masters">
                                    <a href="{{ route('attendance') }}"><i
                                            class="ti ti-fingerprint fs-16 me-2"></i><span>Attendance</span></a>
                                </li>
                                @endif
                                <li data-section="all sales ecommerce shiprocket inventory integrations masters">
                                    <a href="{{ route('logout') }}"><i
                                            class="ti ti-logout fs-16 me-2"></i><span>Logout</span> </a>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </div>
            </div>

        </div>
        <!-- /Main Wrapper -->

        @if (class_exists(\App\Support\UserAccess::class) && class_exists(\App\Models\Designation::class) && view()->exists('admin.partials.bulk-role-permissions-modal'))
            @include('admin.partials.bulk-role-permissions-modal', [
                'dashboardOptions' => \App\Support\UserAccess::dashboardOptions(),
                'modulePermissionGroups' => \App\Support\UserAccess::modulePermissionGroups(),
                'actionPermissionGroups' => \App\Support\UserAccess::actionPermissionGroups(),
                'dataScopeOptions' => \App\Support\UserAccess::dataScopeOptions(),
                'permissionRolePresets' => \App\Support\UserAccess::permissionRolePresetOptions(),
                'bulkPermissionUserTypes' => \App\Support\UserAccess::bulkAssignableUserTypes(),
                'designations' => $permissionDesignations ?? collect(),
                'hideBulkPermissionDescriptions' => true,
            ])
        @endif

        <script>
            $(document).on('click', '.permission-select-section, .permission-clear-section', function() {
                const $section = $(this).closest('[data-permission-section]');
                const $checkboxes = $section.find('.permission-checkbox').not('.bulk-permission-checkbox');

                if (!$checkboxes.length) {
                    return;
                }

                $checkboxes.prop('checked', $(this).hasClass('permission-select-section'));
                $checkboxes.first().trigger('change');
            });

            $(document).on('change', '.permission-checkbox, .data-scope-select', function() {
                $(this).closest('form').find('.permissions-customized').val('1');
            });

            $(document).on('click', '.permission-select-section, .permission-clear-section', function() {
                $(this).closest('form').find('.permissions-customized').val('1');
            });

            $(document).on('show.bs.modal', '.modal', function() {
                $(this).find('form .permissions-customized').val('0');
            });

            $(function() {
                const userId = {{ auth()->id() ?? 'null' }};
                const storageKey = userId ? 'hitayu_active_section_' + userId : 'hitayu_active_section_guest';
                const availableSections = $('.section-control').map(function() {
                    return $(this).data('section');
                }).get().filter(function(section, index, sections) {
                    return sections.indexOf(section) === index;
                });
                const savedSection = @json(auth()->user()?->active_section);
                const browserSection = window.localStorage ? window.localStorage.getItem(storageKey) : null;
                const dashboardSection = @json($currentDashboardSection);
                let currentSection = dashboardSection || savedSection || browserSection || 'all';

                if (currentSection !== 'all' && !availableSections.includes(currentSection)) {
                    currentSection = availableSections.includes(browserSection) ? browserSection : 'all';
                }

                function sectionAllows($item, section) {
                    const allowed = String($item.attr('data-section')).split(/\s+/);
                    return section === 'all' || allowed.includes(section) || allowed.includes('all');
                }

                function setSidebarSection(section, persist = true) {
                    if (!availableSections.includes(section)) {
                        section = 'all';
                    }

                    if (window.localStorage) {
                        window.localStorage.setItem(storageKey, section);
                    }

                    // Save to database via AJAX
                    if (persist && userId) {
                        $.ajax({
                            url: '/user-active-section',
                            type: 'PUT',
                            headers: {
                                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                                'Content-Type': 'application/json'
                            },
                            data: JSON.stringify({
                                active_section: section
                            }),
                            error: function() {}
                        });
                    }

                    // Update sidebar visibility
                    $('#sidebar-menu [data-section]').each(function() {
                        if (sectionAllows($(this), section)) {
                            $(this).show();
                        } else {
                            $(this).hide();
                        }
                    });

                    // Update section-aware header actions
                    $('.link-nav[data-section]').each(function() {
                        if (sectionAllows($(this), section)) {
                            $(this).show();
                        } else {
                            $(this).hide();
                        }
                    });

                    // Update active button styling
                    $('.section-control').removeClass('active').attr('aria-selected', 'false');
                    $('.section-control').filter(function() {
                        return $(this).data('section') === section;
                    }).addClass('active').attr('aria-selected', 'true');

                    currentSection = section;
                }

                $('.section-control').on('click', function(e) {
                    e.preventDefault();
                    setSidebarSection($(this).data('section'));
                });

                // Apply the active route section and keep it as the user's last workspace.
                setSidebarSection(currentSection || 'all', Boolean(dashboardSection));

                // Prevent sidebar from closing when clicking menu items
                $('#sidebar-menu').on('click', 'a', function(e) {
                    e.stopPropagation();
                });

                // Prevent sidebar item clicks from causing collapse
                $(document).on('click', '#sidebar-menu li', function(e) {
                    e.stopPropagation();
                });

                // Prevent submenu from collapsing sidebar
                $('.submenu-open').on('click', function(e) {
                    e.stopPropagation();
                });

                (function () {
                    const modalEl = document.getElementById('attendancePunchModal');

                    if (!modalEl) {
                        return;
                    }

                    const form = document.getElementById('attendancePunchForm');
                    const video = document.getElementById('attendanceVideo');
                    const photoPreview = document.getElementById('attendancePhotoPreview');
                    const canvas = document.getElementById('attendanceCanvas');
                    const statusEl = document.getElementById('attendancePunchStatus');
                    const captureBtn = document.getElementById('attendanceCaptureBtn');
                    const retakeBtn = document.getElementById('attendanceRetakeBtn');
                    const confirmBtn = document.getElementById('attendanceConfirmBtn');

                    let mediaStream = null;
                    let capturedPhoto = null;
                    let capturedPosition = null;

                    function setStatus(message, isError) {
                        statusEl.textContent = message || '';
                        statusEl.classList.toggle('text-danger', Boolean(isError));
                        statusEl.classList.toggle('text-muted', !isError);
                    }

                    function stopCamera() {
                        if (mediaStream) {
                            mediaStream.getTracks().forEach((track) => track.stop());
                            mediaStream = null;
                        }
                    }

                    function startCamera() {
                        captureBtn.disabled = true;

                        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                            setStatus('Camera access is not supported in this browser.', true);
                            return;
                        }

                        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' } })
                            .then(function (stream) {
                                mediaStream = stream;
                                video.srcObject = stream;
                                captureBtn.disabled = false;
                            })
                            .catch(function () {
                                setStatus('Please allow camera access to punch attendance.', true);
                            });
                    }

                    function requestLocation(onSuccess) {
                        if (!navigator.geolocation) {
                            setStatus('Geolocation is not supported by this browser.', true);
                            return;
                        }

                        navigator.geolocation.getCurrentPosition(
                            function (position) {
                                capturedPosition = {
                                    latitude: position.coords.latitude,
                                    longitude: position.coords.longitude,
                                    accuracy: position.coords.accuracy || '',
                                };
                                if (onSuccess) {
                                    onSuccess();
                                }
                            },
                            function () {
                                setStatus('Please allow location access to punch attendance.', true);
                            }, {
                                enableHighAccuracy: true,
                                timeout: 10000,
                                maximumAge: 0,
                            }
                        );
                    }

                    function resetModalState() {
                        capturedPhoto = null;
                        capturedPosition = null;
                        video.classList.remove('d-none');
                        photoPreview.classList.add('d-none');
                        captureBtn.classList.remove('d-none');
                        retakeBtn.classList.add('d-none');
                        confirmBtn.classList.add('d-none');
                        confirmBtn.disabled = true;
                        setStatus('');
                    }

                    modalEl.addEventListener('shown.bs.modal', function () {
                        resetModalState();
                        startCamera();
                        requestLocation();
                    });

                    modalEl.addEventListener('hidden.bs.modal', function () {
                        stopCamera();
                        resetModalState();
                    });

                    captureBtn.addEventListener('click', function () {
                        canvas.width = video.videoWidth;
                        canvas.height = video.videoHeight;
                        canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
                        capturedPhoto = canvas.toDataURL('image/jpeg', 0.85);

                        photoPreview.src = capturedPhoto;
                        photoPreview.classList.remove('d-none');
                        video.classList.add('d-none');
                        stopCamera();

                        captureBtn.classList.add('d-none');
                        retakeBtn.classList.remove('d-none');
                        confirmBtn.classList.remove('d-none');

                        setStatus('Confirming location...');
                        requestLocation(function () {
                            confirmBtn.disabled = false;
                            setStatus('Ready to confirm.');
                        });
                    });

                    retakeBtn.addEventListener('click', function () {
                        capturedPhoto = null;
                        photoPreview.classList.add('d-none');
                        video.classList.remove('d-none');
                        captureBtn.classList.remove('d-none');
                        retakeBtn.classList.add('d-none');
                        confirmBtn.classList.add('d-none');
                        confirmBtn.disabled = true;
                        setStatus('');
                        startCamera();
                    });

                    confirmBtn.addEventListener('click', function () {
                        if (!capturedPhoto || !capturedPosition) {
                            return;
                        }

                        confirmBtn.disabled = true;
                        $(form).find('.attendancePhotoInput').val(capturedPhoto);
                        $(form).find('.attendanceLatitude').val(capturedPosition.latitude);
                        $(form).find('.attendanceLongitude').val(capturedPosition.longitude);
                        $(form).find('.attendanceAccuracy').val(capturedPosition.accuracy);
                        stopCamera();
                        form.submit();
                    });
                })();

                (function () {
                    const breakBtn = document.getElementById('attendanceBreakBtn');

                    if (!breakBtn) {
                        return;
                    }

                    const form = document.getElementById('attendanceBreakForm');
                    const idleLabel = breakBtn.dataset.idleLabel || breakBtn.textContent.trim();

                    breakBtn.addEventListener('click', function () {
                        if (!navigator.geolocation) {
                            alert('Geolocation is not supported by this browser.');
                            return;
                        }

                        breakBtn.disabled = true;
                        breakBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Locating…';

                        navigator.geolocation.getCurrentPosition(
                            function (position) {
                                $(form).find('.attendanceBreakLatitude').val(position.coords.latitude);
                                $(form).find('.attendanceBreakLongitude').val(position.coords.longitude);
                                $(form).find('.attendanceBreakAccuracy').val(position.coords.accuracy || '');
                                form.submit();
                            },
                            function () {
                                breakBtn.disabled = false;
                                breakBtn.innerHTML = '<i class="ti ti-coffee"></i>' + idleLabel;
                                alert('Please allow location access to record your break.');
                            },
                            {
                                enableHighAccuracy: true,
                                timeout: 10000,
                                maximumAge: 0,
                            }
                        );
                    });
                })();
            });
        </script>

        <script>
            (function () {
                const badge = $('.call-notif-badge');
                const list = $('.call-notif-list');
                const empty = '<div class="text-center text-muted small py-3 call-notif-empty">No notifications yet</div>';
                let lastUnreadCount = null;
                let audioCtx = null;
                const seenNotificationIds = new Set();

                // Browsers block audio until a user gesture has occurred on the
                // page, so lazily create/resume a single shared AudioContext on
                // interaction rather than trying to play on page load. Some
                // browsers (notably Safari) create a fresh AudioContext already
                // suspended even inside a gesture handler, so resume() must be
                // called explicitly right after creating it, not just when an
                // existing context happens to be suspended. Keep listening
                // (rather than a one-shot listener) since a single failed
                // unlock attempt would otherwise permanently silence the chime
                // for the rest of the page's lifetime.
                function unlockAudio() {
                    if (!audioCtx) {
                        const Ctx = window.AudioContext || window.webkitAudioContext;
                        if (!Ctx) {
                            return;
                        }
                        audioCtx = new Ctx();
                    }

                    if (audioCtx.state === 'suspended') {
                        audioCtx.resume().catch(function () {});
                    }
                }

                ['click', 'keydown', 'touchstart'].forEach(function (evt) {
                    document.addEventListener(evt, unlockAudio, { passive: true });
                });

                function playChime() {
                    unlockAudio();

                    if (!audioCtx || audioCtx.state !== 'running') {
                        return;
                    }

                    const now = audioCtx.currentTime;

                    [880, 1108].forEach(function (freq, i) {
                        const osc = audioCtx.createOscillator();
                        const gain = audioCtx.createGain();
                        const start = now + i * 0.12;

                        osc.type = 'sine';
                        osc.frequency.value = freq;
                        gain.gain.setValueAtTime(0, start);
                        gain.gain.linearRampToValueAtTime(0.2, start + 0.02);
                        gain.gain.exponentialRampToValueAtTime(0.001, start + 0.3);

                        osc.connect(gain).connect(audioCtx.destination);
                        osc.start(start);
                        osc.stop(start + 0.32);
                    });
                }

                function escapeHtml(value) {
                    return $('<div>').text(value || '').html();
                }

                function moneyValue(value, fallback) {
                    if (typeof value === 'string' && value.trim() !== '') {
                        return value;
                    }

                    if (typeof fallback === 'number' && !Number.isNaN(fallback)) {
                        return 'Rs. ' + fallback.toLocaleString('en-IN', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });
                    }

                    return 'Rs. 0.00';
                }

                function notificationMeta(notification) {
                    if (notification.event === 'payment_received') {
                        return {
                            title: notification.is_full_payment ? 'Payment Received' : 'Partial Payment Received',
                            icon: 'ti-currency-rupee',
                            tone: 'is-success',
                            toastType: 'success',
                            message: notification.message || 'Payment received for an order.',
                        };
                    }

                    if (notification.event === 'call_missed') {
                        return {
                            title: 'Missed Call',
                            icon: 'ti-phone-x',
                            tone: 'is-danger',
                            toastType: 'error',
                            message: notification.message || 'Missed call notification.',
                        };
                    }

                    if (notification.event === 'call_answered') {
                        return {
                            title: 'Call Answered',
                            icon: 'ti-phone-check',
                            tone: 'is-info',
                            toastType: 'info',
                            message: notification.message || 'Call answered notification.',
                        };
                    }

                    return {
                        title: 'Notification',
                        icon: 'ti-bell',
                        tone: '',
                        toastType: 'info',
                        message: notification.message || 'New notification.',
                    };
                }

                function showPaymentAlert(notification, meta) {
                    $('.payment-alert-backdrop').remove();

                    const received = moneyValue(notification.formatted_amount, Number(notification.amount || 0));
                    const pending = moneyValue(notification.formatted_balance_amount, Number(notification.balance_amount || 0));
                    const reference = notification.payment_tracking_summary || notification.provider_payment_id || notification.provider_order_id || '';
                    const url = notification.url || '';
                    const alert = $(
                        '<div class="payment-alert-backdrop" role="dialog" aria-modal="true" aria-label="' + escapeHtml(meta.title) + '">' +
                            '<div class="payment-alert-card">' +
                                '<div class="payment-alert-head">' +
                                    '<span class="payment-alert-icon"><i class="ti ti-currency-rupee"></i></span>' +
                                    '<div>' +
                                        '<h5 class="payment-alert-title">' + escapeHtml(meta.title) + '</h5>' +
                                        '<p class="payment-alert-subtitle">' + escapeHtml(meta.message) + '</p>' +
                                    '</div>' +
                                    '<button type="button" class="payment-alert-close" aria-label="Close">&times;</button>' +
                                '</div>' +
                                '<div class="payment-alert-body">' +
                                    (reference ? '<div class="payment-alert-reference">' +
                                        '<span class="payment-alert-label">Tracking Reference</span>' +
                                        '<span class="payment-alert-value">' + escapeHtml(reference) + '</span>' +
                                    '</div>' : '') +
                                    '<div class="payment-alert-grid">' +
                                        '<div class="payment-alert-metric">' +
                                            '<span class="payment-alert-label">Received</span>' +
                                            '<span class="payment-alert-value text-success">' + escapeHtml(received) + '</span>' +
                                        '</div>' +
                                        '<div class="payment-alert-metric">' +
                                            '<span class="payment-alert-label">Balance Amount</span>' +
                                            '<span class="payment-alert-value">' + escapeHtml(pending) + '</span>' +
                                        '</div>' +
                                    '</div>' +
                                '</div>' +
                                '<div class="payment-alert-footer">' +
                                    '<button type="button" class="btn btn-light btn-sm payment-alert-dismiss">Close</button>' +
                                    (url ? '<button type="button" class="btn btn-success btn-sm payment-alert-view"><i class="ti ti-eye me-1"></i>View Order</button>' : '') +
                                '</div>' +
                            '</div>' +
                        '</div>'
                    );

                    alert.on('click', '.payment-alert-close, .payment-alert-dismiss', function () {
                        alert.remove();
                    });

                    alert.on('click', '.payment-alert-view', function () {
                        window.location.href = url;
                    });

                    alert.on('click', function (event) {
                        if (event.target === alert[0]) {
                            alert.remove();
                        }
                    });

                    const activeModal = $('.modal.show').last();
                    (activeModal.length ? activeModal : $('body')).append(alert);
                    setTimeout(function () {
                        alert.fadeOut(200, function () { alert.remove(); });
                    }, 12000);
                }

                function render(notifications) {
                    if (!notifications.length) {
                        list.html(empty);
                        return;
                    }

                    list.html(notifications.map(function (n) {
                        const meta = notificationMeta(n);
                        const unreadClass = n.read ? '' : 'bg-light';
                        const reference = n.payment_tracking_summary || n.provider_payment_id || n.provider_order_id || '';
                        return '<a href="' + (n.url || 'javascript:void(0);') + '" class="list-group-item list-group-item-action call-notif-item ' + unreadClass + '" data-id="' + n.id + '">' +
                            '<div class="d-flex align-items-start gap-2">' +
                                '<span class="notification-icon ' + meta.tone + '"><i class="ti ' + meta.icon + '"></i></span>' +
                                '<div class="flex-grow-1">' +
                                    '<div class="notification-title">' + escapeHtml(meta.title) + '</div>' +
                                    '<div class="notification-message">' + escapeHtml(meta.message) + '</div>' +
                                    (reference ? '<div class="text-success fw-semibold" style="font-size: 11px;">' + escapeHtml(reference) + '</div>' : '') +
                                    '<div class="text-muted" style="font-size: 11px;">' + escapeHtml(n.created_at) + '</div>' +
                                '</div>' +
                            '</div>' +
                        '</a>';
                    }).join(''));
                }

                function popupToast(notification) {
                    const meta = notificationMeta(notification);

                    if (notification.event === 'payment_received') {
                        showPaymentAlert(notification, meta);
                        return;
                    }

                    if (typeof toastr === 'undefined') {
                        return;
                    }

                    const toast = toastr[meta.toastType] || toastr.info;

                    toast(meta.message, meta.title, {
                        timeOut: 8000,
                        extendedTimeOut: 4000,
                        closeButton: true,
                        escapeHtml: true,
                        tapToDismiss: false,
                        onclick: function () {
                            if (notification.url) {
                                window.location.href = notification.url;
                            }
                        },
                    });
                }

                function refresh() {
                    $.getJSON('{{ route('staff-notifications.unread') }}', function (data) {
                        const count = data.unread_count || 0;
                        const notifications = data.notifications || [];

                        // Skip popups/chime on the very first load (these may already
                        // be unread from before this page opened) — only alert for
                        // ones that have genuinely arrived since the last check.
                        if (lastUnreadCount !== null && count > lastUnreadCount) {
                            playChime();

                            notifications
                                .filter(function (n) { return !n.read && !seenNotificationIds.has(n.id); })
                                .forEach(popupToast);
                        }

                        notifications.forEach(function (n) { seenNotificationIds.add(n.id); });
                        lastUnreadCount = count;

                        if (count > 0) {
                            badge.text(count > 99 ? '99+' : count).removeClass('d-none');
                        } else {
                            badge.addClass('d-none');
                        }
                        render(notifications);
                    });
                }

                list.on('click', '.call-notif-item', function () {
                    const id = $(this).data('id');
                    $.post('{{ url('/staff-notifications') }}/' + id + '/read', {
                        _token: $('meta[name="csrf-token"]').attr('content')
                    });
                });

                $('.call-notif-mark-all').on('click', function () {
                    $.post('{{ route('staff-notifications.read-all') }}', {
                        _token: $('meta[name="csrf-token"]').attr('content')
                    }, function () {
                        refresh();
                    });
                });

                $('#callNotificationsDropdown').on('show.bs.dropdown', refresh);

                window.refreshCallNotifications = refresh;

                refresh();
                setInterval(refresh, 30000);
            })();
        </script>

        @if (config('services.firebase.vapid_key'))
            <script src="https://www.gstatic.com/firebasejs/10.13.2/firebase-app-compat.js"></script>
            <script src="https://www.gstatic.com/firebasejs/10.13.2/firebase-messaging-compat.js"></script>
            <script>
                (function () {
                    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
                        return;
                    }

                    firebase.initializeApp({
                        apiKey: @json(config('services.firebase.api_key')),
                        authDomain: @json(config('services.firebase.auth_domain')),
                        projectId: @json(config('services.firebase.project_id')),
                        storageBucket: @json(config('services.firebase.storage_bucket')),
                        messagingSenderId: @json(config('services.firebase.messaging_sender_id')),
                        appId: @json(config('services.firebase.app_id')),
                    });

                    const messaging = firebase.messaging();
                    const vapidKey = @json(config('services.firebase.vapid_key'));

                    navigator.serviceWorker.register('/firebase-messaging-sw.js').then(function (registration) {
                        function registerToken() {
                            messaging.getToken({ vapidKey: vapidKey, serviceWorkerRegistration: registration })
                                .then(function (token) {
                                    if (!token) {
                                        return;
                                    }

                                    $.post('{{ route('device-tokens.store') }}', {
                                        _token: $('meta[name="csrf-token"]').attr('content'),
                                        token: token,
                                    });
                                })
                                .catch(function () {});
                        }

                        if (Notification.permission === 'granted') {
                            registerToken();
                        } else if (Notification.permission === 'default') {
                            Notification.requestPermission().then(function (permission) {
                                if (permission === 'granted') {
                                    registerToken();
                                }
                            });
                        }
                    }).catch(function () {});

                    messaging.onMessage(function () {
                        if (typeof window.refreshCallNotifications === 'function') {
                            window.refreshCallNotifications();
                        }
                    });
                })();
            </script>
        @endif

        @if ($canUseAttendance)
            <div class="modal fade" id="attendancePunchModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">{{ $attendanceButtonLabel }} - Face Verification</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body text-center">
                            <p class="text-muted small mb-3">We need your camera and location to verify your attendance.</p>
                            <video id="attendanceVideo" autoplay playsinline muted style="width:100%;max-width:360px;border-radius:12px;background:#000;"></video>
                            <img id="attendancePhotoPreview" class="d-none" style="width:100%;max-width:360px;border-radius:12px;" alt="Captured attendance photo">
                            <canvas id="attendanceCanvas" class="d-none"></canvas>
                            <div id="attendancePunchStatus" class="small mt-3 text-muted"></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-outline-secondary d-none" id="attendanceRetakeBtn">
                                <i class="ti ti-refresh me-1"></i>Retake
                            </button>
                            <button type="button" class="btn btn-primary" id="attendanceCaptureBtn" disabled>
                                <i class="ti ti-camera me-1"></i>Capture Photo
                            </button>
                            <button type="button" class="btn btn-success d-none" id="attendanceConfirmBtn" disabled>
                                <i class="ti ti-circle-check me-1"></i>Confirm Punch
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
