{{-- Activity form: $a = MarketingActivity (new or existing), $plan, $owners, $models, $branches --}}
@php $aud = $a->audience ?? []; $sid = $a->exists ? $a->id : 'new'; @endphp
<div class="form-grid">
    @include('partials.forms.select', ['name' => 'channel', 'label' => 'Channel', 'options' => config('crm.marketing.channels'), 'value' => $a->channel ?? 'whatsapp', 'required' => true, 'id' => "ch_{$sid}"])
    @include('partials.forms.field', ['name' => 'title', 'label' => 'Activity', 'value' => $a->title, 'required' => true, 'maxlength' => 150, 'id' => "ti_{$sid}"])
    @include('partials.forms.field', ['name' => 'scheduled_at', 'label' => 'When', 'type' => 'datetime-local', 'value' => ($a->scheduled_at ?? $plan->week_start->copy()->setTime(9, 0))->format('Y-m-d\TH:i'), 'id' => "sc_{$sid}"])
    @include('partials.forms.select', ['name' => 'owner_id', 'label' => 'Owner', 'options' => $owners, 'value' => $a->owner_id ?? auth()->id(), 'id' => "ow_{$sid}"])
    @include('partials.forms.field', ['name' => 'offer', 'label' => 'Offer', 'value' => $a->offer, 'maxlength' => 255, 'id' => "of_{$sid}", 'placeholder' => '10% off service kits until Saturday'])
    @include('partials.forms.field', ['name' => 'budget', 'label' => 'Budget (KES)', 'type' => 'number', 'step' => '1', 'value' => (float) $a->budget ?: null, 'id' => "bu_{$sid}"])
    @include('partials.forms.field', ['name' => 'target_leads', 'label' => 'Target leads', 'type' => 'number', 'step' => '1', 'value' => $a->target_leads ?: null, 'id' => "tl_{$sid}"])
    @include('partials.forms.field', ['name' => 'message', 'label' => 'SMS text ({name} = first name; opt-out line added automatically)', 'type' => 'textarea', 'value' => $a->message, 'maxlength' => 1000, 'full' => true, 'id' => "ms_{$sid}", 'showIf' => 'channel:sms|email'])
    @include('partials.forms.field', ['name' => 'whatsapp_template', 'label' => 'WhatsApp template name (approved by Meta)', 'value' => $a->whatsapp_template, 'maxlength' => 120, 'id' => "wt_{$sid}", 'showIf' => 'channel:whatsapp'])
    <div class="span-2" data-show-if="channel:sms|whatsapp"><span class="label">Audience (customers) — only those with marketing consent for the channel are messaged</span></div>
    @include('partials.forms.select', ['name' => 'aud_types[]', 'label' => 'Customer types', 'options' => config('sales.customer_types'), 'value' => $aud['types'] ?? [], 'multiple' => true, 'errorKey' => 'aud_types', 'id' => "at_{$sid}", 'showIf' => 'channel:sms|whatsapp'])
    @include('partials.forms.select', ['name' => 'aud_models[]', 'label' => 'Own vehicle model', 'options' => $models, 'value' => $aud['vehicle_model_ids'] ?? [], 'multiple' => true, 'errorKey' => 'aud_models', 'id' => "am_{$sid}", 'showIf' => 'channel:sms|whatsapp'])
    @include('partials.forms.select', ['name' => 'aud_branch_id', 'label' => 'Home branch', 'options' => $branches, 'value' => $aud['branch_id'] ?? null, 'empty' => 'Any', 'id' => "ab_{$sid}", 'showIf' => 'channel:sms|whatsapp'])
    @include('partials.forms.select', ['name' => 'aud_payment_mode', 'label' => 'Terms', 'options' => ['cash' => 'Cash', 'credit' => 'Credit'], 'value' => $aud['payment_mode'] ?? null, 'empty' => 'Any', 'id' => "ap_{$sid}", 'showIf' => 'channel:sms|whatsapp'])
    @include('partials.forms.field', ['name' => 'aud_ordered_within_days', 'label' => 'Bought in the last … days', 'type' => 'number', 'step' => 1, 'value' => $aud['ordered_within_days'] ?? null, 'id' => "ao_{$sid}", 'showIf' => 'channel:sms|whatsapp'])
    @include('partials.forms.field', ['name' => 'aud_not_ordered_days', 'label' => 'Not bought for … days (win-back)', 'type' => 'number', 'step' => 1, 'value' => $aud['not_ordered_days'] ?? null, 'id' => "an_{$sid}", 'showIf' => 'channel:sms|whatsapp'])
    @include('partials.forms.field', ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'value' => $a->notes, 'maxlength' => 2000, 'full' => true, 'id' => "no_{$sid}"])
</div>
