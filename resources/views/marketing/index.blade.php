@extends('layouts.app')
@section('title', 'Weekly marketing plans')

@section('content')
    <div class="page-header">
        <div>
            <h1>Weekly marketing plans</h1>
            <p>Each week: objectives, budget and dated activities, approved before they run. Messages go only to customers with marketing consent for that channel; leads are credited to activities through their code.</p>
        </div>
    </div>
    @if ($errors->any())<div class="alert alert-error" role="alert"><x-icon name="alert"/><span>@foreach (array_unique($errors->all()) as $m){{ $m }}@if (! $loop->last)<br>@endif @endforeach</span></div>@endif

    @can('marketing.manage')
        <form method="POST" action="{{ route('marketing.store') }}" class="card" data-loading novalidate>
            @csrf
            <div class="card-header"><h2 class="card-title">Plan a week</h2></div>
            <div class="card-body"><div class="form-grid">
                @include('partials.forms.field', ['name' => 'week_start', 'label' => 'Week (any day; Monday is used)', 'type' => 'date', 'required' => true, 'value' => now()->next(\Carbon\Carbon::MONDAY)->toDateString()])
                @include('partials.forms.select', ['name' => 'branch_id', 'label' => 'Branch', 'options' => $branches, 'empty' => 'Company-wide'])
                @include('partials.forms.field', ['name' => 'title', 'label' => 'Theme', 'required' => true, 'maxlength' => 150, 'placeholder' => 'Service-kit promotion for D-Max owners'])
                @include('partials.forms.field', ['name' => 'objectives', 'label' => 'Objectives & targets', 'type' => 'textarea', 'maxlength' => 5000, 'full' => true, 'placeholder' => '40 leads, 15 quotations, KES 600k parts sales from filter kits'])
            </div></div>
            <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Create plan</button></div>
        </form>
    @endcan

    <div class="card"><div class="dt-wrap">
        <table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
            <thead><tr><th>Week</th><th>Branch</th><th>Theme</th><th data-class="text-end">Activities</th><th data-class="text-end">Budget (KES)</th><th>Status</th></tr></thead>
            <tbody>
            @foreach ($plans as $p)
                <tr>
                    <td data-order="{{ $p->week_start->timestamp }}"><a href="{{ route('marketing.show', $p) }}" class="strong">{{ $p->weekLabel() }}</a></td>
                    <td>{{ $p->branch?->name ?? 'Company-wide' }}</td><td>{{ $p->title }}</td><td>{{ $p->activities_count }}</td>
                    <td>{{ number_format((float) $p->budget, 0) }}</td><td>{!! $p->statusBadge() !!}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
@endsection
