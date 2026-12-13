{{-- Base for mPDF documents. Tables only (mPDF has no flexbox/grid). Sections: title, meta (right of header), content --}}
@php
    $accent = \App\Support\Pdf::brandColor();
    $logo   = \App\Support\Pdf::logoPath();
    $orgName = setting('organization.trading_name') ?: (setting('organization.legal_name') ?: setting('branding.system_name'));
@endphp
<html>
<head>
<style>
    body{font-family:inter;font-size:8.6pt;color:#1f2328;line-height:1.45}
    .title{font-family:intersemibold;font-size:15pt;color:#111;letter-spacing:.4pt}
    .docno{font-family:jetbrainsmono;font-weight:bold;font-size:10.5pt;color:{{ $accent }}}
    .muted{color:#6b7280}.small{font-size:7.4pt}.right{text-align:right}.center{text-align:center}
    .mono{font-family:jetbrainsmono;font-size:8pt}
    .strong,b{font-family:intersemibold;font-weight:normal}
    table{border-collapse:collapse}
    .head td{vertical-align:top}
    .org{font-family:intersemibold;font-size:10.5pt;color:#111}
    .rule{border-bottom:0.7mm solid {{ $accent }};margin:4mm 0 5mm 0}
    .meta td{padding:0.4mm 0 0.4mm 3mm;font-size:8.2pt}
    .meta .k{color:#6b7280}
    .box{border:0.2mm solid #dfe3e8;background:#fafbfc;padding:3mm 3.2mm;vertical-align:top}
    .box-title{font-family:intermedium;font-size:6.8pt;text-transform:uppercase;color:{{ $accent }};letter-spacing:.6pt;margin-bottom:1.2mm}
    .lines{width:100%;margin-top:5mm}
    .lines th{font-family:intermedium;font-weight:normal;background:{{ $accent }};color:#fff;font-size:7pt;text-transform:uppercase;letter-spacing:.4pt;text-align:left;padding:2.2mm 2mm}
    .lines th.right{text-align:right}
    .lines td{padding:2.1mm 2mm;border-bottom:0.2mm solid #e5e7eb;vertical-align:top}
    .lines tr.alt td{background:#f7f8fa}
    .totals{margin-top:3mm}
    .totals td{padding:1.4mm 2mm}
    .totals .grand td{border-top:0.5mm solid {{ $accent }};font-family:intersemibold;font-size:10.5pt;padding-top:2mm}
    .sign td{padding-top:16mm;vertical-align:bottom}
    .sign .line{border-top:0.3mm solid #9ca3af;padding-top:1.5mm}
    .badge{font-family:intersemibold;color:#b91c1c}
    .blank{border-bottom:0.3mm solid #9ca3af}
    .note{margin-top:6mm;padding:2.5mm 3mm;background:#f7f8fa;border-left:0.8mm solid {{ $accent }};font-size:7.6pt;color:#4b5563}
</style>
</head>
<body>
<table width="100%" class="head">
    <tr>
        <td width="56%">
            @if ($logo)<img src="{{ $logo }}" style="height:16mm;max-width:70mm"><br>@endif
            <div class="org" style="margin-top:1.5mm">{{ $orgName }}</div>
            <div class="muted small">
                @if (setting('organization.kra_pin'))PIN {{ setting('organization.kra_pin') }}<br>@endif
                {{ collect([setting('organization.po_box'), setting('organization.address'), setting('organization.city')])->filter()->implode(', ') }}<br>
                {{ collect([setting('organization.phone'), setting('organization.email')])->filter()->implode('  ·  ') }}
                @if (setting('organization.website'))<br>{{ preg_replace('#^https?://#', '', setting('organization.website')) }}@endif
            </div>
        </td>
        <td width="44%" class="right">
            <div class="title">@yield('title')</div>
            <div class="docno" style="margin:1mm 0 2mm 0">@yield('number')</div>
            <table align="right" class="meta">@yield('meta')</table>
        </td>
    </tr>
</table>
<div class="rule"></div>
@yield('content')
</body>
</html>
