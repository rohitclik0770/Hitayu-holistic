@php
    $companyService = app(\App\Services\CompanySettingsService::class);
    $companySettings = $companySettings ?? $companyService->data();
    $companyName = $companySettings['name'] ?? (config('app.name') ?: 'Hitayu Holistic Healthcare');
    $companyAddress = $companyAddress ?? $companyService->addressLine($companySettings);
    $companyPhone = $companySettings['phone'] ?? '-';
    $companyEmail = $companySettings['email'] ?? '-';
    $companyGst = $companySettings['gst_number'] ?? '-';
    $companyWebsite = $companySettings['website'] ?? null;
    $companyPan = $companySettings['pan_number'] ?? null;
    $companyLogoUrl = $companyService->logoUrl($companySettings);
    $companyBankDetails = $companySettings['bank_details'] ?? null;
    $companyTerms = $companySettings['terms'] ?? null;
    $vendorName = $vendor?->company_name ?: ($vendor?->name ?: '-');
    $vendorContact = $vendor?->phone ?: '-';
    $vendorAddress = $vendor?->address ?: '-';
    $vendorGst = $vendor?->gst_number ?: 'N/A';
    $rows = collect($rows ?? []);
    $grandQty = (int) $rows->sum('qty');
    $grandSubtotal = (float) $rows->sum('subtotal');
    $grandGst = (float) $rows->sum('gst_amount');
    $grandTotal = (float) $rows->sum('total');
@endphp

<style>
    .challan-toolbar {
        border-radius: 8px 8px 0 0;
        background: linear-gradient(90deg, #2f6f25, #79b94b);
        color: #fff;
        padding: 20px 22px;
    }

    .challan-page {
        background: #fff;
        border: 1px solid #1f2937;
        padding: 24px;
    }

    .challan-company {
        border: 1px solid #4b5563;
        padding: 26px 16px 20px;
        text-align: center;
    }

        .challan-company h2 {
            color: #020617;
            font-size: 30px;
        font-weight: 800;
        margin: 0 0 6px;
            letter-spacing: 0;
        }

        .challan-company-logo {
            max-width: 90px;
            max-height: 70px;
            object-fit: contain;
            margin-bottom: 10px;
        }

    .challan-company p,
    .challan-box p {
        margin: 0 0 5px;
        color: #243042;
        font-size: 14px;
    }

    .challan-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        border-left: 1px solid #4b5563;
        border-right: 1px solid #4b5563;
        border-bottom: 1px solid #4b5563;
    }

    .challan-box {
        min-height: 150px;
        padding: 12px 14px;
    }

    .challan-box + .challan-box {
        border-left: 1px solid #4b5563;
    }

    .challan-box-title {
        color: #111827;
        font-size: 15px;
        margin-bottom: 6px;
    }

    .challan-table {
        width: 100%;
        border-collapse: collapse;
        color: #030712;
        font-size: 13px;
    }

    .challan-table th,
    .challan-table td {
        border: 1px solid #111827;
        padding: 7px 6px;
        vertical-align: top;
    }

    .challan-table th {
        background: #f8fafc;
        font-weight: 700;
    }

        .challan-signature {
            min-height: 130px;
        border-left: 1px solid #111827;
        border-right: 1px solid #111827;
        border-bottom: 1px solid #111827;
        padding: 10px 14px;
            text-align: right;
        }

        .challan-notes {
            border-left: 1px solid #111827;
            border-right: 1px solid #111827;
            border-bottom: 1px solid #111827;
            padding: 10px 14px;
            color: #334155;
            font-size: 13px;
        }

    .challan-signature-name {
        margin-bottom: 48px;
        color: #334155;
    }

    @media print {
        body {
            background: #fff !important;
        }

        .challan-no-print,
        .page-header,
        .sidebar,
        .header,
        .sidebar-overlay {
            display: none !important;
        }

        .page-wrapper,
        .content {
            margin: 0 !important;
            padding: 0 !important;
        }

        .card {
            border: 0 !important;
            box-shadow: none !important;
        }

        .challan-page {
            border: 1px solid #111827;
            padding: 10px;
        }
    }
</style>

<div class="card border-0 shadow-sm">
    <div class="challan-toolbar d-flex justify-content-between align-items-center gap-3 challan-no-print">
        <h5 class="text-white mb-0">{{ $documentTitle }}</h5>
        <button type="button" class="btn btn-light text-success fw-semibold" onclick="window.print()">
            <i class="ti ti-printer me-1"></i>Print
        </button>
    </div>

    <div class="card-body bg-white p-3 p-lg-4">
        <div class="challan-page">
            <div class="challan-company">
                @if ($companyLogoUrl)
                    <img src="{{ $companyLogoUrl }}" alt="{{ $companyName }} logo" class="challan-company-logo">
                @endif
                <h2>{{ $companyName }}</h2>
                <p>{{ $companyAddress }}</p>
                <p>Phone: {{ $companyPhone ?: '-' }} Email: {{ $companyEmail ?: '-' }}</p>
                @if ($companyWebsite)
                    <p>Website: {{ $companyWebsite }}</p>
                @endif
                <p>GST: {{ $companyGst ?: '-' }} @if ($companyPan) PAN: {{ $companyPan }} @endif</p>
            </div>

            <div class="challan-grid">
                <div class="challan-box">
                    <div class="challan-box-title">(Vendor Details)</div>
                    <p><strong>Name:</strong> {{ $vendorName }}</p>
                    <p><strong>Contact:</strong> {{ $vendorContact }}</p>
                    <p><strong>Address:</strong> {{ $vendorAddress }}</p>
                    <p><strong>GST No:</strong> {{ $vendorGst }}</p>
                </div>
                <div class="challan-box">
                    <div class="challan-box-title">Document Detail</div>
                    @foreach ($details as $label => $value)
                        <p><strong>{{ $label }}:</strong> {{ $value ?: '-' }}</p>
                    @endforeach
                </div>
            </div>

            <div class="table-responsive">
                <table class="challan-table">
                    <thead>
                        <tr>
                            <th style="width:48px;">S.No</th>
                            <th>Description of goods</th>
                            <th style="width:120px;">Article/SKU</th>
                            <th style="width:130px;">Variant</th>
                            <th style="width:95px;">Price</th>
                            <th style="width:75px;">Qty</th>
                            <th style="width:100px;">SubTotal</th>
                            <th style="width:80px;">GST (%)</th>
                            <th style="width:105px;">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $index => $row)
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <td>{{ $row['description'] }}</td>
                                <td>{{ $row['sku'] ?: '-' }}</td>
                                <td>{{ $row['variant'] ?: '-' }}</td>
                                <td>{{ number_format((float) $row['price'], 2) }}</td>
                                <td>{{ number_format((int) $row['qty']) }}</td>
                                <td>{{ number_format((float) $row['subtotal'], 2) }}</td>
                                <td>{{ number_format((float) $row['gst_rate'], 2) }}</td>
                                <td>{{ number_format((float) $row['total'], 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted">No items available.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        @foreach (($extraTotals ?? []) as $label => $amount)
                            <tr>
                                <td colspan="8" class="fw-semibold text-end">{{ $label }}</td>
                                <td>{{ number_format((float) $amount, 2) }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td colspan="5" class="fw-semibold">Total</td>
                            <td class="fw-semibold">{{ number_format($grandQty) }}</td>
                            <td class="fw-semibold">{{ number_format($grandSubtotal, 2) }}</td>
                            <td class="fw-semibold">{{ number_format($grandGst, 2) }}</td>
                            <td class="fw-semibold">{{ number_format($grandTotal + (float) collect($extraTotals ?? [])->sum(), 2) }}</td>
                        </tr>
                        <tr>
                            <td colspan="8" class="fw-semibold">R/O Total Amount</td>
                            <td class="fw-semibold">{{ number_format(round($grandTotal + (float) collect($extraTotals ?? [])->sum()), 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            @if ($companyBankDetails || $companyTerms)
                <div class="challan-notes">
                    @if ($companyBankDetails)
                        <div><strong>Bank Details:</strong> {{ $companyBankDetails }}</div>
                    @endif
                    @if ($companyTerms)
                        <div><strong>Terms:</strong> {{ $companyTerms }}</div>
                    @endif
                </div>
            @endif

            <div class="challan-signature">
                <div class="challan-signature-name">{{ $companyName }}</div>
                <div>Auth. Signatory</div>
            </div>
        </div>
    </div>
</div>
