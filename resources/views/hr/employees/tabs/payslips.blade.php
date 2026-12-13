<div class="card">
    <div class="card-header"><h2 class="card-title">Payslips</h2></div>
    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable data-order='[[0,"desc"]]'>
        <thead><tr><th>Period</th><th>Run</th><th data-class="text-end">Gross</th><th data-class="text-end">PAYE</th><th data-class="text-end">Deductions</th><th data-class="text-end">Net</th><th data-orderable="false"></th></tr></thead>
        <tbody>@foreach ($payslips as $p)
            <tr><td data-order="{{ $p->run->period }}">{{ $p->run->periodLabel() }}</td><td class="mono small">{{ $p->run->number }}{{ $p->run->type === 'supplementary' ? ' (supp.)' : '' }}</td>
                <td>{{ number_format((float) $p->gross, 2) }}</td><td>{{ number_format((float) $p->paye, 2) }}</td><td>{{ number_format((float) $p->total_deductions, 2) }}</td>
                <td class="strong">{{ number_format((float) $p->net_pay, 2) }}</td>
                <td class="text-end"><a href="{{ route('payroll.payslip', $p) }}" class="btn btn-ghost btn-sm">View</a><a href="{{ route('payroll.payslip.pdf', $p) }}" target="_blank" class="btn btn-ghost btn-sm">PDF</a></td></tr>
        @endforeach</tbody>
    </table></div>
</div>
