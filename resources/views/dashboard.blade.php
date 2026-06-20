<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Admin layout">
    <meta name="keywords" content="admin, dashboard, crm, inventory">
    <meta name="author" content="Admin">
    <meta name="robots" content="index, follow">

    <title>Admin Dashboard</title>

    <link rel="shortcut icon" type="image/x-icon" href="/favicon/favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="/favicon/apple-touch-icon.png">

    <link rel="stylesheet" href="/admin/css/bootstrap.min.css">
    <link rel="stylesheet" href="/admin/css/bootstrap-datetimepicker.min.css">
    <link rel="stylesheet" href="/admin/css/animate.css">
    <link rel="stylesheet" href="/admin/css/feather.css">
    <link rel="stylesheet" href="/admin/css/select2.min.css">
    <link rel="stylesheet" href="/admin/css/quill.snow.css">
    <link rel="stylesheet" href="/admin/css/bootstrap-tagsinput.css">
    <link rel="stylesheet" href="/admin/css/tabler-icons.min.css">
    <link rel="stylesheet" href="/dataTables/datatables.min.css">
    <link rel="stylesheet" href="/admin/css/fontawesome.min.css">
    <link rel="stylesheet" href="/admin/css/all.min.css">
    <link rel="stylesheet" href="/admin/css/nano.min.css">
    <link rel="stylesheet" href="/admin/css/style.css">

    <style>
        .section-btn.active {
            box-shadow: 0 0 0 3px rgba(0, 0, 0, 0.15);
            font-weight: 600;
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

        .staff-sidebar-label {
            padding: 8px 14px 4px;
            font-size: 11px;
            font-weight: 700;
            color: #6c757d;
            text-transform: uppercase;
        }
    </style>

    <script src="/admin/js/jquery-3.7.1.min.js"></script>
</head>

<body>
    <div id="global-loader">
        <div class="whirly-loader"></div>
    </div>

    <div class="main-wrapper">
        <div class="header">
            <div class="main-header">
                <div class="header-left active">
                    <a href="#" class="logo logo-normal">
                        <img src="/admin/images/logo.webp" alt="Logo" style="height: 45px; width: 45px;">
                    </a>
                    <a href="#" class="logo logo-white">
                        <img src="/admin/images/logo-white.svg" alt="Logo">
                    </a>
                    <a href="#" class="logo-small">
                        <img src="/admin/images/logo.webp" alt="Logo" class="company-sidebar-icon">
                    </a>
                    <a href="#" class="logo-small-white">
                        <img src="/admin/images/logo.webp" alt="Logo" class="company-sidebar-icon">
                    </a>
                </div>

                <a id="mobile_btn" class="mobile_btn" href="#sidebar">
                    <span class="bar-icon">
                        <span></span>
                        <span></span>
                        <span></span>
                    </span>
                </a>

                <ul class="nav user-menu ps-3">
                    <div class="d-flex align-items-center gap-2 flex-grow-1">
                        <div class="d-flex gap-2 flex-wrap">
                            <li class="nav-item">
                                <button class="btn btn-sm btn-primary section-btn d-inline-flex align-items-center gap-1" data-section="sales">
                                    <i class="ti ti-triangle-inverted"></i>Sales
                                </button>
                            </li>
                            <li class="nav-item">
                                <button class="btn btn-sm btn-primary section-btn d-inline-flex align-items-center gap-1" data-section="inventory">
                                    <i class="ti ti-device-laptop"></i>Inventory
                                </button>
                            </li>
                            <li class="nav-item">
                                <button class="btn btn-sm btn-primary section-btn d-inline-flex align-items-center gap-1" data-section="dispatch">
                                    <i class="ti ti-compass"></i>Dispatch
                                </button>
                            </li>
                            <li class="nav-item">
                                <button class="btn btn-sm btn-primary section-btn d-inline-flex align-items-center gap-1" data-section="employee">
                                    <i class="ti ti-user-check"></i>Employee Tracking
                                </button>
                            </li>
                        </div>
                    </div>

                    <li class="nav-item dropdown link-nav" data-section="all sales inventory dispatch">
                        <a href="javascript:void(0);" class="btn btn-success btn-md d-inline-flex align-items-center gap-1" data-bs-toggle="dropdown" data-bs-auto-close="outside">
                            <i class="ti ti-user-edit"></i> Staff Management
                        </a>
                        <div class="dropdown-menu dropdown-xl dropdown-menu-center staff-management-menu">
                            <div class="row g-3">
                                <div class="col-lg-6">
                                    <div class="staff-menu-group">
                                        <div class="staff-menu-group-title">
                                            <i class="ti ti-chart-arrows-vertical"></i> Sales Team
                                        </div>
                                        <div class="staff-menu-grid">
                                            <a href="#" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-user-edit"></i></span>
                                                <span><p>Coordinator</p></span>
                                            </a>
                                            <a href="#" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-user-star"></i></span>
                                                <span><p>VP</p></span>
                                            </a>
                                            <a href="#" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-users-group"></i></span>
                                                <span><p>SM/SE</p></span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="staff-menu-group">
                                        <div class="staff-menu-group-title">
                                            <i class="ti ti-package"></i> Inventory & Dispatch Staff
                                        </div>
                                        <div class="staff-menu-grid">
                                            <a href="#" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-package"></i></span>
                                                <span><p>Staff</p></span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="staff-menu-group">
                                        <div class="staff-menu-group-title">
                                            <i class="ti ti-shield-cog"></i> Permissions
                                        </div>
                                        <div class="staff-menu-grid">
                                            <a href="#" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-shield-cog"></i></span>
                                                <span><p>Role Permissions</p></span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="staff-menu-group">
                                        <div class="staff-menu-group-title">
                                            <i class="ti ti-id-badge-2"></i> Designation
                                        </div>
                                        <div class="staff-menu-grid">
                                            <a href="#" class="staff-menu-link">
                                                <span class="link-icon"><i class="ti ti-id-badge-2"></i></span>
                                                <span><p>Designations</p></span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </li>

                    <li class="nav-item dropdown link-nav" data-section="master">
                        <a href="javascript:void(0);" class="btn btn-danger btn-md d-inline-flex align-items-center gap-1" data-bs-toggle="dropdown" data-bs-auto-close="outside">
                            <i class="ti ti-adjustments"></i> Masters
                        </a>
                        <div class="dropdown-menu dropdown-xl dropdown-menu-center">
                            <div class="row g-2" id="mastersDynamicMenu"></div>
                        </div>
                    </li>

                    <li class="nav-item nav-item-box">
                        <a href="javascript:void(0);" id="btnFullscreen"><i class="ti ti-maximize"></i></a>
                    </li>
                    <li class="nav-item nav-item-box">
                        <a href="#"><i class="ti ti-settings"></i></a>
                    </li>
                    <li class="nav-item dropdown has-arrow main-drop profile-nav">
                        <a href="javascript:void(0);" class="nav-link userset" data-bs-toggle="dropdown">
                            <span class="user-info p-0">
                                <span class="user-letter">
                                    <img src="/admin/images/avator1.jpg" alt="User" class="img-fluid">
                                </span>
                            </span>
                        </a>
                        <div class="dropdown-menu menu-drop-user">
                            <div class="profileset d-flex align-items-center">
                                <span class="user-img me-2">
                                    <img src="/admin/images/avator1.jpg" alt="User">
                                </span>
                                <div>
                                    <h6 class="fw-medium">Admin User</h6>
                                    <p>Administrator</p>
                                </div>
                            </div>
                            <a class="dropdown-item" href="#"><i class="ti ti-user-circle me-2"></i>My Profile</a>
                            <a class="dropdown-item" href="#"><i class="ti ti-settings-2 me-2"></i>Settings</a>
                            <hr class="my-2">
                            <a class="dropdown-item logout" href="#"><i class="ti ti-logout me-2"></i>Logout</a>
                        </div>
                    </li>
                </ul>

                <div class="dropdown mobile-user-menu">
                    <a href="javascript:void(0);" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fa fa-ellipsis-v"></i>
                    </a>
                    <div class="dropdown-menu dropdown-menu-right">
                        <a class="dropdown-item" href="#">My Profile</a>
                        <a class="dropdown-item" href="#">Settings</a>
                        <a class="dropdown-item" href="#">Logout</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="sidebar" id="sidebar">
            <div class="sidebar-logo">
                <a href="#" class="logo logo-normal">
                    <img src="/admin/images/logo.webp" alt="Logo" style="height: 45px; width: 45px;">
                </a>
                <a href="#" class="logo logo-white">
                    <img src="/admin/images/logo-white.svg" alt="Logo">
                </a>
                <a href="#" class="logo-small">
                    <img src="/admin/images/logo.webp" alt="Logo" class="company-sidebar-icon">
                </a>
                <a href="#" class="logo-small-white">
                    <img src="/admin/images/logo.webp" alt="Logo" class="company-sidebar-icon">
                </a>
                <a id="toggle_btn" href="javascript:void(0);">
                    <i data-feather="chevrons-left" class="feather-16"></i>
                </a>
            </div>

            <div class="modern-profile p-3 pb-0">
                <div class="text-center rounded bg-light p-3 mb-4 user-profile">
                    <div class="avatar avatar-lg online mb-3">
                        <img src="/admin/images/avator1.jpg" alt="User" class="img-fluid rounded-circle">
                    </div>
                    <h6 class="fs-14 fw-bold mb-1">Admin User</h6>
                    <p class="fs-12 mb-0">Administrator</p>
                </div>
                <div class="sidebar-nav mb-3">
                    <ul class="nav nav-tabs nav-tabs-solid nav-tabs-rounded nav-justified bg-transparent" role="tablist">
                        <li class="nav-item"><a class="nav-link active border-0" href="#">Menu</a></li>
                        <li class="nav-item"><a class="nav-link border-0" href="#">Chats</a></li>
                        <li class="nav-item"><a class="nav-link border-0" href="#">Inbox</a></li>
                    </ul>
                </div>
            </div>

            <div class="sidebar-header p-3 pb-0 pt-2">
                <div class="text-center rounded bg-light p-2 mb-4 sidebar-profile d-flex align-items-center">
                    <div class="avatar avatar-md online">
                        <img src="/admin/images/avator1.jpg" alt="User" class="img-fluid rounded-circle">
                    </div>
                    <div class="text-start sidebar-profile-info ms-2">
                        <h6 class="fs-14 fw-bold mb-1">Admin User</h6>
                        <p class="fs-12">Administrator</p>
                    </div>
                </div>
                <div class="d-flex align-items-center justify-content-between menu-item mb-3">
                    <a href="#" class="btn btn-sm btn-icon bg-light"><i class="ti ti-layout-grid-remove"></i></a>
                    <a href="#" class="btn btn-sm btn-icon bg-light"><i class="ti ti-brand-hipchat"></i></a>
                    <a href="#" class="btn btn-sm btn-icon bg-light"><i class="ti ti-message"></i></a>
                    <a href="#" class="btn btn-sm btn-icon bg-light position-relative"><i class="ti ti-bell"></i><span class="notification-status-dot"></span></a>
                    <a href="#" class="btn btn-sm btn-icon bg-light"><i class="ti ti-settings"></i></a>
                </div>
            </div>

            <div class="sidebar-inner slimscroll">
                <div id="sidebar-menu" class="sidebar-menu">
                    <ul>
                        <li class="submenu-open">
                            <h6 class="submenu-hdr">Main</h6>
                            <ul>
                                <li class="active" data-section="all sales staff masters employee">
                                    <a href="#"><i class="ti ti-layout-grid fs-16 me-2"></i><span>Dashboard</span></a>
                                </li>
                                <li data-section="inventory">
                                    <a href="#"><i class="ti ti-layout-dashboard fs-16 me-2"></i><span>Inventory Dashboard</span></a>
                                </li>
                                <li data-section="dispatch">
                                    <a href="#"><i class="ti ti-layout-dashboard fs-16 me-2"></i><span>Dispatch Dashboard</span></a>
                                </li>

                                <li class="submenu mt-2" data-section="staff all sales inventory dispatch">
                                    <a href="javascript:void(0);"><i class="ti ti-user-edit fs-16 me-2"></i><span>Staff Management</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li class="staff-sidebar-label">Sales</li>
                                        <li><a href="#">Coordinator</a></li>
                                        <li><a href="#">VP</a></li>
                                        <li><a href="#">Sale Manager/Executive</a></li>
                                        <li class="staff-sidebar-label">Inventory</li>
                                        <li><a href="#">Staff</a></li>
                                        <li class="staff-sidebar-label">Masters</li>
                                        <li><a href="#">Designations</a></li>
                                    </ul>
                                </li>

                                <li data-section="masters all">
                                    <a href="#"><i class="ti ti-user-edit fs-16 me-2"></i><span>Customers</span></a>
                                </li>

                                <li class="submenu mt-2" data-section="masters all" data-master-type="partner-master">
                                    <a href="javascript:void(0);"><i class="ti ti-user fs-16 me-2"></i><span>Partner Management</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">Dealer Category</a></li>
                                        <li><a href="#">Dealer</a></li>
                                        <li><a href="#">Partner Types</a></li>
                                    </ul>
                                </li>

                                <li class="submenu" data-section="masters all" data-master-type="general-masters">
                                    <a href="javascript:void(0);"><i class="ti ti-layout-sidebar-right-collapse fs-16 me-2"></i><span>Masters</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">Business Category</a></li>
                                        <li><a href="#">Department</a></li>
                                        <li><a href="#">Property Stage</a></li>
                                        <li><a href="#">Sources</a></li>
                                        <li><a href="#">Property Category</a></li>
                                        <li><a href="#">Property Sub Category</a></li>
                                        <li><a href="#">Lead Status</a></li>
                                    </ul>
                                </li>

                                <li data-section="masters all">
                                    <a href="#"><i class="ti ti-truck fs-16 me-2"></i><span>Vehicle</span></a>
                                </li>

                                <li class="submenu" data-section="masters all" data-master-type="product-master">
                                    <a href="javascript:void(0);"><i class="ti ti-chart-bar fs-16 me-2"></i><span>Product Master</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">Product Category</a></li>
                                        <li><a href="#">Product Sub Category</a></li>
                                        <li><a href="#">Product UOM</a></li>
                                        <li><a href="{{ route('products') }}">Product</a></li>
                                        <li><a href="#">BOM Master</a></li>
                                    </ul>
                                </li>

                                <li class="submenu" data-section="inventory">
                                    <a href="javascript:void(0);"><i class="ti ti-device-laptop fs-16 me-2"></i><span>Purchase Order</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">Generate PO</a></li>
                                        <li><a href="#">Pending Approval</a></li>
                                        <li><a href="#">Generating PO</a></li>
                                        <li><a href="#">Purchases</a></li>
                                        <li><a href="#">MRN</a></li>
                                        <li><a href="#">Partial Approved</a></li>
                                        <li><a href="#">Full Approved</a></li>
                                        <li><a href="#">MRN Product Wise</a></li>
                                    </ul>
                                </li>

                                <li class="submenu" data-section="inventory">
                                    <a href="javascript:void(0);"><i class="ti ti-calendar fs-16 me-2"></i><span>Purchase Return</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">Add Purchase Return</a></li>
                                        <li><a href="#">Return Challan</a></li>
                                    </ul>
                                </li>

                                <li class="submenu" data-section="sales">
                                    <a href="javascript:void(0);"><i class="ti ti-triangle-inverted fs-16 me-2"></i><span>Lead Management</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">Add Lead</a></li>
                                        <li><a href="#">New Lead</a></li>
                                        <li><a href="#">Follow Up</a></li>
                                        <li><a href="#">Converted</a></li>
                                        <li><a href="#">Rejected</a></li>
                                    </ul>
                                </li>

                                <li class="submenu" data-section="sales">
                                    <a href="javascript:void(0);"><i class="ti ti-shield-up fs-16 me-2"></i><span>Quotes</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">Requested Quotes</a></li>
                                        <li><a href="#">Generated Quotes</a></li>
                                    </ul>
                                </li>

                                <li class="submenu" data-section="sales">
                                    <a href="javascript:void(0);"><i class="ti ti-world fs-16 me-2"></i><span>Performa Invoice (PI)</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">Requested Performa</a></li>
                                        <li><a href="#">Generated Performa</a></li>
                                    </ul>
                                </li>

                                <li class="submenu" data-section="inventory sales dispatch">
                                    <a href="javascript:void(0);"><i class="ti ti-file fs-16 me-2"></i><span>Order Management</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">New Orders</a></li>
                                        <li><a href="#">Pending Orders</a></li>
                                        <li><a href="#">Completed Orders</a></li>
                                        <li><a href="#">Cancelled Order</a></li>
                                        <li><a href="#">View Pick Tickets</a></li>
                                    </ul>
                                </li>

                                <li data-section="inventory sales">
                                    <a href="#"><i class="ti ti-exchange fs-16 me-2"></i><span>Sale Return</span></a>
                                </li>

                                <li class="submenu" data-section="dispatch">
                                    <a href="javascript:void(0);"><i class="ti ti-compass fs-16 me-2"></i><span>Dispatch Management</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">Dispatch Plan</a></li>
                                        <li><a href="#">Ready to Deliver</a></li>
                                        <li><a href="#">Delivered</a></li>
                                    </ul>
                                </li>

                                <li class="submenu" data-section="inventory">
                                    <a href="javascript:void(0);"><i class="ti ti-chart-bar fs-16 me-2"></i><span>Stock Reports</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">Current Stock</a></li>
                                        <li><a href="#">Defected Stock/Scrap Stock</a></li>
                                    </ul>
                                </li>

                                <li class="submenu" data-section="inventory">
                                    <a href="javascript:void(0);"><i class="ti ti-arrows-transfer-up fs-16 me-2"></i><span>Transfer</span><span class="menu-arrow"></span></a>
                                    <ul>
                                        <li><a href="#">Transfer Stocks</a></li>
                                        <li><a href="#">View Challans</a></li>
                                    </ul>
                                </li>

                                <li data-section="employee">
                                    <a href="#"><i class="ti ti-user-check fs-16 me-2"></i><span>Attendance</span></a>
                                </li>
                                <li data-section="employee">
                                    <a href="#"><i class="ti ti-map-2 fs-16 me-2"></i><span>Location Tracking</span></a>
                                </li>
                                <li data-section="all sales inventory dispatch service staff masters employee">
                                    <a href="#"><i class="ti ti-logout fs-16 me-2"></i><span>Logout</span></a>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="page-wrapper">
            <div class="content">
                @yield('content')
            </div>
        </div>
    </div>

    <script>
        $(function () {
            let currentSection = 'all';

            function setSidebarSection(section) {
                currentSection = section || 'all';

                $('#sidebar-menu [data-section]').each(function () {
                    const allowed = String($(this).attr('data-section')).split(/\s+/);

                    if (currentSection === 'all' || allowed.includes(currentSection)) {
                        $(this).show();
                    } else {
                        $(this).hide();
                    }
                });

                $('.section-btn').removeClass('active');
                $('.section-btn[data-section="' + currentSection + '"]').addClass('active');
            }

            $('.section-btn').on('click', function (e) {
                e.preventDefault();
                setSidebarSection($(this).data('section'));
            });

            $('#sidebar-menu').on('click', 'a', function (e) {
                e.stopPropagation();
            });

            $(document).on('click', '#sidebar-menu li', function (e) {
                e.stopPropagation();
            });

            $('.submenu-open').on('click', function (e) {
                e.stopPropagation();
            });

            const mastersMenu = {
                main: [
                    { name: 'Customers', icon: 'ti ti-user-edit', url: '#' },
                    { name: 'Partner Management', icon: 'ti ti-user', key: 'partner' },
                    { name: 'Masters', icon: 'ti ti-layout-sidebar-right-collapse', key: 'general' },
                    { name: 'Product Masters', icon: 'ti ti-chart-bar', key: 'product' },
                    { name: 'Vendor', icon: 'ti ti-truck', url: '#' },
                    { name: 'Vehicle', icon: 'ti ti-truck', url: '#' },
                    { name: 'Warehouse', icon: 'ti ti-building-warehouse', url: '#' }
                ],
                product: [
                    { name: 'Back', key: 'main', icon: 'ti ti-arrow-left' },
                    { name: 'Product Category', icon: 'ti ti-category', url: '#' },
                    { name: 'Product Sub Category', icon: 'ti ti-sitemap', url: '#' },
                    { name: 'Product UOM', icon: 'ti ti-ruler', url: '#' },
                    { name: 'Products', icon: 'ti ti-package', url: @json(route('products')) },
                    { name: 'BOM Master', icon: 'ti ti-list-check', url: '#' }
                ],
                partner: [
                    { name: 'Back', key: 'main', icon: 'ti ti-arrow-left' },
                    { name: 'Dealer Category', icon: 'ti ti-category', url: '#' },
                    { name: 'Dealer', icon: 'ti ti-user', url: '#' },
                    { name: 'Partner Types', icon: 'ti ti-users', url: '#' }
                ],
                general: [
                    { name: 'Back', key: 'main', icon: 'ti ti-arrow-left' },
                    { name: 'Business Category', icon: 'ti ti-category', url: '#' },
                    { name: 'Department', icon: 'ti ti-building', url: '#' },
                    { name: 'Property Stage', icon: 'ti ti-progress', url: '#' },
                    { name: 'Sources', icon: 'ti ti-link', url: '#' },
                    { name: 'Lead Status', icon: 'ti ti-flag', url: '#' }
                ]
            };

            function renderMenu(type = 'main') {
                let html = '';

                mastersMenu[type].forEach(function (item) {
                    html += `
                        <div class="col">
                            <a href="${item.url || 'javascript:void(0);'}" class="link-item dynamic-link" data-key="${item.key || ''}">
                                <span class="link-icon"><i class="${item.icon || 'ti ti-circle'}"></i></span>
                                <p>${item.name}</p>
                            </a>
                        </div>`;
                });

                $('#mastersDynamicMenu').empty().html(html);
            }

            $(document).on('click', '#mastersDynamicMenu .dynamic-link', function (e) {
                const key = $(this).attr('data-key');
                if (key && mastersMenu[key]) {
                    e.preventDefault();
                    e.stopPropagation();
                    renderMenu(key);
                }
            });

            $('.link-nav[data-section="master"]').on('shown.bs.dropdown', function () {
                renderMenu('main');
            });

            setSidebarSection('all');
        });
    </script>

    <script src="/admin/js/bootstrap.bundle.min.js"></script>
    <script src="/admin/js/feather.min.js"></script>
    <script src="/admin/js/jquery.slimscroll.min.js"></script>
    <script src="/admin/js/select2.min.js"></script>
    <script src="/admin/js/moment.min.js"></script>
    <script src="/admin/js/bootstrap-datetimepicker.min.js"></script>
    <script src="/dataTables/datatables.min.js"></script>
    <script src="/admin/js/script.js"></script>
</body>
</html>
