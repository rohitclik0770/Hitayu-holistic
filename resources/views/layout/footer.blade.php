<style>
    .admin-footer {
        box-sizing: border-box;
        gap: 12px;
        margin-left: 252px;
        max-width: calc(100% - 252px);
        width: calc(100% - 252px);
    }

    .admin-footer p {
        margin-bottom: 0;
        min-width: 0;
    }

    .admin-footer .footer-credit {
        overflow-wrap: anywhere;
        text-align: right;
    }

    @media (min-width: 991.98px) {
        body.mini-sidebar .admin-footer {
            margin-left: 86px;
            max-width: calc(100% - 86px);
            width: calc(100% - 86px);
        }

        body.mini-sidebar.expand-menu .admin-footer {
            margin-left: 252px;
            max-width: calc(100% - 252px);
            width: calc(100% - 252px);
        }

        .sidebarrightmenu .admin-footer {
            margin-left: 350px;
            max-width: calc(100% - 350px);
            width: calc(100% - 350px);
        }
    }

    @media (max-width: 991.96px) {
        .admin-footer {
            margin-left: 0;
            max-width: 100%;
            width: 100%;
        }

        .admin-footer .footer-credit {
            text-align: left;
        }
    }
</style>

<div class="footer admin-footer d-sm-flex align-items-center justify-content-between border-top bg-white p-3">
    <p class="mb-0 text-gray-9">2026 @ Hitayu Holistics. All Right Reserved</p>
    <p class="footer-credit">Designed & Developed by <a href="javascript:void(0);" class="text-primary">Clikzop Innovations</a></p>
</div>
</div>
</div>
<!-- /Main Wrapper -->


<!-- jQuery -->
<script data-cfasync="false" src="/admin/js/jquery-3.7.1.min.js"></script>

<!-- Feather Icon JS -->
<script data-cfasync="false" src="/admin/js/feather.min.js"></script>

<!-- Slimscroll JS -->
<script data-cfasync="false" src="/admin/js/jquery.slimscroll.min.js"></script>

<!-- Datatable JS -->
<script data-cfasync="false" src="/admin/js/jquery.dataTables.min.js"></script>
{{-- <script data-cfasync="false" src="/admin/js/dataTables.bootstrap5.min.js"></script> --}}
<script src="/dataTables/datatables.min.js"></script>

<!-- Bootstrap Core JS -->
<script data-cfasync="false" src="/admin/js/bootstrap.bundle.min.js"></script>

<!-- Quill JS -->
<script data-cfasync="false" src="/admin/js/quill.min.js"></script>

<!-- Select2 JS -->
<script data-cfasync="false" src="/admin/js/select2.min.js"></script>

<!-- Select2 Initialization -->
<script data-cfasync="false">
    $(document).ready(function() {
        // Initialize Select2 for all select elements
        // Targets: form-select (Bootstrap), select (custom), select2 (legacy)
        // This includes both single select and multiple select elements
        $('.MySelect').each(function() {
            var $this = $(this);
            var isMultiple = $this.attr('multiple') !== undefined;

            var options = {
                width: '100%',
                allowClear: true,
                placeholder: isMultiple ? "Select option(s)" : "Select an option"
            };

            // For multiple selects, preserve the multi-select functionality
            if (isMultiple) {
                options.multiple = true;
            }

            $this.select2(options);
        });

        // Reinitialize Select2 for dynamically added selects (e.g., from AJAX)
        $(document).on('change', '.MySelect', function() {
            if (!$(this).hasClass('select2-hidden-accessible')) {
                $(this).select2({
                    width: '100%',
                    allowClear: true,
                    placeholder: $(this).attr('multiple') !== undefined ? "Select option(s)" :
                        "Select an option"
                });
            }
        });
    });
</script>


<!-- DataTables Buttons JS (1.x compatible) -->
<script data-cfasync="false" src="https://cdn.datatables.net/buttons/1.7.1/js/dataTables.buttons.min.js"></script>
<script data-cfasync="false" src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.bootstrap4.min.js"></script>

<!-- JSZip for Excel export -->
<script data-cfasync="false" src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>

<!-- PDFMake for PDF export -->
<script data-cfasync="false" src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.3/pdfmake.min.js"></script>
<script data-cfasync="false" src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.3/vfs_fonts.min.js"></script>

<!-- DataTables HTML5 export buttons -->
<script data-cfasync="false" src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.html5.min.js"></script>
<script data-cfasync="false" src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.print.min.js"></script>
<script data-cfasync="false" src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.colVis.min.js"></script>
<script data-cfasync="false" src="/admin/js/chart.min.js"></script>
<script data-cfasync="false" src="/admin/js/chart-data_1.js"></script>

<!-- Chart JS -->
{{-- <script data-cfasync="false" src="/admin/js/jquery.peity.min.js"></script> --}}
<script data-cfasync="false" src="/admin/js/chart-data.js"></script>

<!-- ApexCharts -->
<script data-cfasync="false" src="/assets/plugins/apexchart/apexcharts.min.js"></script>
<script data-cfasync="false" src="/assets/plugins/apexchart/chart-data.js"></script>

<!-- Color Picker JS -->
<script data-cfasync="false" src="/admin/js/pickr.es5.min.js"></script>

<!-- Moment.js for Date/Time -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/moment.min.js"></script>

<!-- DateRangePicker JS and CSS -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css">
<script src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>

<!-- Custom JS -->
<script data-cfasync="false" src="/admin/js/theme-colorpicker.js"></script>
<script data-cfasync="false" src="/admin/js/script.js"></script>

<!-- Rocket Loader Disabled due to script loading issues -->
<!-- <script src="/admin/js/rocket-loader.min.js" data-cf-settings="4eb94832f85929b2ef942c65-|49" defer=""></script> -->

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/css/toastr.min.css">

<script data-cfasync="false" src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/js/toastr.min.js"></script>

<script data-cfasync="false">
    $(document).ready(function() {

        toastr.options = {
            closeButton: true,
            debug: false,
            newestOnTop: false,
            progressBar: true,
            positionClass: "toast-top-right",
            preventDuplicates: false,
            onclick: null,
            showDuration: "300",
            hideDuration: "1000",
            timeOut: "5000",
            extendedTimeOut: "1000",
            showEasing: "swing",
            hideEasing: "linear",
            showMethod: "fadeIn",
            hideMethod: "fadeOut"
        };

        @if (session('success'))
            toastr.success("{{ session('success') }}");
        @endif

        @if (session('error'))
            toastr.error("{{ session('error') }}");
        @endif

        @if (session('warning'))
            toastr.warning("{{ session('warning') }}");
        @endif

        @if (isset($errors) && $errors->any())
            toastr.error(@json($errors->first()));
        @endif

        function initTooltips() {
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
                bootstrap.Tooltip.getInstance(el)?.dispose();
                new bootstrap.Tooltip(el);
            });
        }

        initTooltips();

        window.initializeAutoDataTables = function(context) {
            if (!$.fn.DataTable) {
                return;
            }

            const $context = context ? $(context) : $(document);

            try {
                $context.find('table.dataTable, table.datatable').each(function() {
                    const table = this;
                    const style = $(table).data('dt-style');
                    const yajraUrl = $(table).data('yajra-url');
                    const filterForm = $(table).data('yajra-filter-form');
                    const hideSearch = $(table).data('dt-hide-search');

                    if ($(table).data('dt-skip')) {
                        return;
                    }

                    if ($.fn.DataTable.isDataTable(table)) {
                        return;
                    }

                    const options = {
                        columnDefs: [{
                            targets: 'no-sort',
                            orderable: false,
                            searchable: false
                        }]
                    };
                    const columns = [];

                    $(table).find('thead th').each(function() {
                        const column = $(this).data('column');

                        if (!column) {
                            return;
                        }

                        columns.push({
                            data: column,
                            name: $(this).data('name') || column,
                            orderable: $(this).data('orderable') !== false,
                            searchable: $(this).data('searchable') !== false
                        });
                    });

                    const orderColumn = $(table).data('dt-order-column');
                    const orderDirection = $(table).data('dt-order-direction');

                    if (orderColumn !== undefined && orderColumn !== null && orderColumn !== '') {
                        options.order = [[parseInt(orderColumn, 10) || 0, orderDirection || 'desc']];
                    }

                    if (yajraUrl) {
                        options.processing = true;
                        options.serverSide = true;
                        options.ajax = {
                            url: yajraUrl,
                            data: function(data) {
                                if (!filterForm) {
                                    return data;
                                }

                                const form = document.querySelector(filterForm);

                                if (!form) {
                                    return data;
                                }

                                new FormData(form).forEach((value, key) => {
                                    data[key] = value;
                                });

                                return data;
                            }
                        };

                        if (columns.length > 0) {
                            options.columns = columns;
                        }
                    }

                    if (style === 'quote-pi') {
                        options.processing = true;
                        options.serverSide = yajraUrl ? true : false;
                        options.responsive = false;
                        options.destroy = true;
                        options.lengthChange = true;
                        options.pageLength = 10;
                        options.searching = true;
                        options.dom = 'lBfrtip';
                        options.buttons = [{
                                extend: 'excel',
                                className: 'btn btn-success'
                            },
                            {
                                extend: 'csv',
                                className: 'btn btn-success'
                            }
                        ];
                    } else {
                        options.dom = hideSearch
                            ? '<"row align-items-center g-2 mb-3"<"col-sm-12 col-md-4"l><"col-sm-12 col-md-8 text-md-end"B>><"row"<"col-sm-12"tr>><"row"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7"p>>'
                            : '<"row align-items-center g-2 mb-3"<"col-sm-12 col-md-3"l><"col-sm-12 col-md-5"B><"col-sm-12 col-md-4"f>><"row"<"col-sm-12"tr>><"row"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7"p>>';
                        options.buttons = [
                            {
                                extend: 'excel',
                                className: 'btn btn-success'
                            },
                            {
                                extend: 'csv',
                                className: 'btn btn-success'
                            }
                        ];
                    }

                    const dataTable = $(table).DataTable(options).on('draw.dt', initTooltips);

                    if (filterForm) {
                        const form = document.querySelector(filterForm);

                        if (form) {
                            form.addEventListener('submit', function(event) {
                                event.preventDefault();
                                dataTable.ajax.reload();
                            });

                            form.querySelectorAll('select').forEach((input) => {
                                input.addEventListener('change', function() {
                                    dataTable.ajax.reload();
                                });
                            });
                        }
                    }
                });
            } catch (e) {
                console.warn('DataTable initialization error:', e);
            }
        }

        window.initializeAutoDataTables();

    });
    // Example starter JavaScript for disabling form submissions if there are invalid fields
    (() => {
        'use strict'

        // Fetch all the forms we want to apply custom Bootstrap validation styles to
        const forms = document.querySelectorAll('.needs-validation')

        // Loop over them and prevent submission
        Array.from(forms).forEach(form => {
            form.addEventListener('submit', event => {
                if (!form.checkValidity()) {
                    event.preventDefault()
                    event.stopPropagation()
                }

                form.classList.add('was-validated')
            }, false)
        })
    })()
</script>

</body>

</html>
