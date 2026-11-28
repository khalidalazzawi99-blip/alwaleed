@extends('layouts.app')

@section('content')

<div class="topbar">
    <h1 class="page-title">{{ __('إدارة الزبائن') }}</h1>
</div>

<div class="card">

    <h2>{{ __('إضافة زبون جديد') }}</h2>

    <form method="POST" action="/customers">
        @csrf

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px">

            <input type="text" name="name" placeholder="{{ __('اسم الزبون') }}" required>

            <input type="text" name="phone" placeholder="{{ __('رقم الهاتف') }}">

            <input type="text" name="company_name" placeholder="{{ __('اسم الشركة') }}">

            <input type="text" name="address" placeholder="{{ __('العنوان') }}">

        </div>

        <br>

        <textarea name="notes" rows="4" placeholder="{{ __('ملاحظات') }}"></textarea>

        <br><br>

        <button type="submit">{{ __('حفظ الزبون') }}</button>

    </form>

</div>

<div class="card">

    <h2>{{ __('قائمة الزبائن') }}</h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0 16px">
        <a href="{{ url('/customers') }}" class="btn" style="{{ $debtsOnly ? '' : 'background:#CDBA9E;color:#17233a' }}">{{ __('كل الزبائن') }}</a>
        <a href="{{ url('/customers?debts_only=1') }}" class="btn" style="{{ $debtsOnly ? 'background:#CDBA9E;color:#17233a' : '' }}">{{ __('المستحقين') }}</a>
        @if($debtsOnly)
            <form id="debtorsPdfForm" method="POST" action="{{ route('customers.debtors.pdf') }}" style="margin:0">
                @csrf
                <button type="submit" id="debtorsPdfButton" class="btn" disabled>{{ __('تصدير المحددين PDF') }}</button>
            </form>
        @endif
    </div>
<input
    type="text"
    id="customerSearch"
    placeholder="{{ __('بحث عن زبون...') }}"
    style="margin-bottom:20px">
    <table>

        <thead>
        <tr>
            @if($debtsOnly)
                <th scope="col">{{ __('تحديد') }}</th>
            @endif
            <th>#</th>
            <th>{{ __('الاسم') }}</th>
            <th>{{ __('messages.remaining_amount') }}</th>
            <th>{{ __('messages.paid_amount') }}</th>
            <th>{{ __('الهاتف') }}</th>
            <th>{{ __('الشركة') }}</th>
            <th>{{ __('العنوان') }}</th>
            <th>{{ __('إجراء') }}</th>
        </tr>
        </thead>

        <tbody>

        @forelse($customers as $customer)

        <tr>
            @if($debtsOnly)
                <td>
                    <input type="checkbox" name="customer_ids[]" value="{{ $customer->id }}" form="debtorsPdfForm"
                           data-remaining-cents="{{ (int) round($customer->remaining_amount * 100) }}"
                           aria-label="{{ __('تحديد') }} {{ $customer->name }}" style="width:16px;height:16px;margin:0;padding:0">
                </td>
            @endif
            <td>{{ $customer->id }}</td>
            <td>
    <a href="/customers/{{ $customer->id }}"
       style="font-weight:700;text-decoration:none;color:#CDBA9E">
        {{ $customer->name }}
    </a>
</td>
            <td style="white-space:nowrap;font-weight:800"><bdi>{{ number_format($customer->remaining_amount, 2) }}</bdi> {{ $companyCurrency }}</td>
            <td style="white-space:nowrap;font-weight:700"><bdi>{{ number_format($customer->paid_amount, 2) }}</bdi> {{ $companyCurrency }}</td>
            <td>{{ $customer->phone }}</td>
            <td>{{ $customer->company_name }}</td>
            <td>{{ $customer->address }}</td>

            <td>
                <div style="display:flex;gap:8px;align-items:center">
                <a href="/customers/{{ $customer->id }}/edit" class="btn">{{ __('تعديل') }}</a>
                <form method="POST" action="/customers/{{ $customer->id }}" style="margin:0">
                    @csrf
                    @method('DELETE')

                    <button type="submit" class="danger">
                        {{ __('حذف') }}
                    </button>
                </form>
                </div>
            </td>
        </tr>

        @empty
        <tr><td colspan="{{ $debtsOnly ? 9 : 8 }}" style="padding:24px;text-align:center;color:#8b94a4">{{ __('لا يوجد زبائن عليهم مبالغ متبقية') }}</td></tr>
        @endforelse

        </tbody>

        @if($debtsOnly)
            <tfoot>
                <tr>
                    <th colspan="3" scope="row">{{ __('إجمالي المبالغ المتبقية للمحددين') }}</th>
                    <th style="white-space:nowrap"><bdi id="selectedDebtorsTotal" aria-live="polite">0.00</bdi> {{ $companyCurrency }}</th>
                    <td colspan="5"></td>
                </tr>
            </tfoot>
        @endif

    </table>

</div>
<script>
@if($debtsOnly)
const debtorsPdfButton = document.getElementById('debtorsPdfButton');
const selectedDebtorsTotal = document.getElementById('selectedDebtorsTotal');
const debtorCheckboxes = Array.from(document.querySelectorAll('input[form="debtorsPdfForm"]'));
const debtorAmountFormat = new Intl.NumberFormat('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
const updateDebtorSelection = () => {
    const selected = debtorCheckboxes.filter(checkbox => checkbox.checked);
    const totalCents = selected.reduce((total, checkbox) => total + Number(checkbox.dataset.remainingCents), 0);
    debtorsPdfButton.disabled = selected.length === 0;
    selectedDebtorsTotal.textContent = debtorAmountFormat.format(totalCents / 100);
};
debtorCheckboxes.forEach(checkbox => checkbox.addEventListener('change', updateDebtorSelection));
window.addEventListener('pageshow', updateDebtorSelection);
updateDebtorSelection();
@endif

document.getElementById('customerSearch').addEventListener('keyup', function () {
    let value = this.value.toLowerCase();
    let rows = document.querySelectorAll('tbody tr');

    rows.forEach(function (row) {
        row.style.display = row.innerText.toLowerCase().includes(value) ? '' : 'none';
    });
});
</script>
@endsection
