{{-- Organisation block for printable documents (LPO, GRN, transfer notes…). --}}
@php $logo = brand_asset('logo_light'); @endphp
@if ($logo)<img src="{{ $logo }}" alt="" style="max-height:56px"><br>@endif
<strong>{{ setting('organization.trading_name') ?: (setting('organization.legal_name') ?: setting('branding.system_name')) }}</strong><br>
@if (setting('organization.kra_pin'))<span class="muted">PIN {{ setting('organization.kra_pin') }}</span><br>@endif
<span class="muted">{{ collect([setting('organization.po_box'), setting('organization.address'), setting('organization.city')])->filter()->implode(', ') }}</span><br>
<span class="muted">{{ collect([setting('organization.phone'), setting('organization.email')])->filter()->implode(' · ') }}</span>
