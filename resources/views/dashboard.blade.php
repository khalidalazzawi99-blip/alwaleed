@extends('layouts.app')
@section('title', __('messages.dashboard').' | Al Waleed')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}?v={{ filemtime(public_path('css/dashboard.css')) }}">
@endpush

@section('content')
@php
    $user = auth()->user();
    $canManage = in_array($user->role, ['admin', 'accountant'], true);
    $english = app()->isLocale('en');
    $label = fn ($arabic, $englishText) => $english ? $englishText : $arabic;
    $logo = asset('images/kudia.png');
    $statement = $canManage && $bank ? route('banks.statement', $bank) : null;
    $bankName = $bank?->name ?? $label('الحسابات البنكية', 'Bank accounts');
    $money = fn ($amount) => number_format($amount, 2);
    $operations = [
        'receipt' => [$label('سندات قبض', 'Receipts'), $label('قبض', 'Receipt'), $receiptsCount],
        'withdrawal' => [$label('سحب', 'Withdrawals'), $label('سحب', 'Withdrawal'), $directWithdrawalsCount],
        'deposit' => [$label('إيداع', 'Deposits'), $label('إيداع', 'Deposit'), $directDepositsCount],
        'payment' => [$label('سندات صرف', 'Payments'), $label('صرف', 'Payment'), $paymentsCount],
    ];
    $operationTotal = array_sum(array_column($operations, 2));
    $chartMax = max(1, $cashFlow->max('incoming'), $cashFlow->max('outgoing'));
@endphp

<div class="company-dashboard">
    @if($bankAccounts->isNotEmpty())
        <form method="GET" action="{{ url('/dashboard') }}" class="card dashboard-account-filter">
            <label for="dashboard-account">{{ $label('الحساب البنكي', 'Bank account') }}</label>
            <select id="dashboard-account" name="cashbox_id">
                @foreach($bankAccounts as $account)
                    <option value="{{ $account->id }}" @selected($bank?->id === $account->id)>{{ $account->name }}</option>
                @endforeach
            </select>
            <button type="submit">{{ $label('عرض التفاصيل', 'Show details') }}</button>
        </form>
    @endif
        <section class="balance-panel" aria-labelledby="balance-title">
            <img class="watermark" src="{{ $logo }}" alt="" width="360">
            <div class="balance-summary">
                <div class="balance-title">
                    <h1 id="balance-title">{{ $bankName }}</h1>
                    <span>{{ $label('حساب بنكي', 'Bank account') }}</span>
                </div>
                <div class="balance-label">{{ $label('الرصيد الحالي', 'Current balance') }}</div>
                @if($bank)
                    <div class="balance-value"><bdi dir="ltr">{{ $money($balance) }} <small>USD</small></bdi></div>
                @else
                    <p>{{ $label('لا توجد حسابات بنكية متاحة لهذه الشركة.', 'No bank accounts are available for your company.') }}</p>
                @endif
                @if($canManage && $bank?->is_active)
                    <div class="actions">
                        <a class="action receipt" href="{{ url('/receipts') }}?cashbox_id={{ $bank->id }}">+ {{ $label('سند قبض', 'Receipt') }}</a>
                        <a class="action payment" href="{{ url('/payments') }}?cashbox_id={{ $bank->id }}">+ {{ $label('سند صرف', 'Payment') }}</a>
                    </div>
                @endif
            </div>
            @if($bank)
                <div class="metrics">
                    <article class="card metric">
                        <h2>{{ $label('إجمالي الداخل', 'Total incoming') }}</h2>
                        <strong class="incoming"><bdi dir="ltr">{{ $money($totalReceipts) }}</bdi></strong>
                        <small><bdi dir="ltr">{{ $receiptsCount }}</bdi> {{ $label('قبض', 'receipts') }} · <bdi dir="ltr">{{ $directDepositsCount }}</bdi> {{ $label('إيداع', 'deposits') }}</small>
                    </article>
                    <article class="card metric">
                        <h2>{{ $label('إجمالي الخارج', 'Total outgoing') }}</h2>
                        <strong class="outgoing"><bdi dir="ltr">{{ $money($totalPayments) }}</bdi></strong>
                        <small><bdi dir="ltr">{{ $paymentsCount }}</bdi> {{ $label('صرف', 'payments') }} · <bdi dir="ltr">{{ $directWithdrawalsCount }}</bdi> {{ $label('سحب', 'withdrawals') }}</small>
                    </article>
                    <article class="card metric">
                        <h2>{{ $label('صافي الحركة', 'Net movement') }}</h2>
                        <strong><bdi dir="ltr">{{ $money($netMovement) }}</bdi></strong>
                    </article>
                    <article class="card metric today">
                        <div><h2>{{ $label('مقبوض اليوم', 'Received today') }}</h2><strong class="incoming"><bdi dir="ltr">{{ $money($todayReceipts) }}</bdi></strong></div>
                        <div><h2>{{ $label('مصروف اليوم', 'Paid today') }}</h2><strong class="outgoing"><bdi dir="ltr">{{ $money($todayPayments) }}</bdi></strong></div>
                    </article>
                </div>
            @endif
        </section>

        @if($bank)
            <div class="analysis-row">
                <section class="card chart-card">
                    <div class="section-title">
                        <h2>{{ $label('التدفق النقدي', 'Cash flow') }}</h2>
                        <div class="legend"><span>{{ $label('الداخل', 'Incoming') }}</span><span>{{ $label('الخارج', 'Outgoing') }}</span></div>
                    </div>
                    <div class="chart" aria-label="{{ $label('التدفق خلال آخر ستة أشهر بالدولار', 'Cash flow over the last six months in USD') }}">
                        @foreach($cashFlow as $month)
                            <div class="month" title="{{ $month['label'] }} · {{ $label('الداخل', 'Incoming') }} {{ $money($month['incoming']) }} USD · {{ $label('الخارج', 'Outgoing') }} {{ $money($month['outgoing']) }} USD">
                                <div class="bars">
                                    <div class="bar receipt" role="img" aria-label="{{ $label('الداخل', 'Incoming') }} {{ $money($month['incoming']) }} USD" style="--height:{{ $month['incoming'] / $chartMax * 100 }}%"></div>
                                    <div class="bar deposit" role="img" aria-label="{{ $label('الخارج', 'Outgoing') }} {{ $money($month['outgoing']) }} USD" style="--height:{{ $month['outgoing'] / $chartMax * 100 }}%"></div>
                                </div>
                                <small>{{ $month['label'] }}</small>
                            </div>
                        @endforeach
                    </div>
                </section>
                <section class="card operations-card">
                    <h2>{{ $label('عمليات الحساب', 'Account transactions') }} — {{ $bankName }}</h2>
                    <strong class="operation-total"><bdi dir="ltr">{{ number_format($operationTotal) }}</bdi></strong>
                    @foreach($operations as $type => [$name, , $count])
                        <div class="operation">
                            <div><span>{{ $name }}</span><bdi dir="ltr">{{ number_format($count) }}</bdi></div>
                            <div class="track" role="progressbar" aria-label="{{ $name }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $operationTotal ? round(100 * $count / $operationTotal) : 0 }}">
                                <span class="{{ $type }}" style="width:{{ $operationTotal ? 100 * $count / $operationTotal : 0 }}%"></span>
                            </div>
                        </div>
                    @endforeach
                </section>
            </div>

            <section class="card vouchers">
                <div class="section-title">
                    <h2>{{ $label('آخر السندات', 'Latest vouchers') }}</h2>
                    @if($statement)<a href="{{ $statement }}">{{ $label('عرض الكل ←', 'View all ←') }}</a>@endif
                </div>
                <div class="table-scroll" tabindex="0" role="region" aria-label="{{ $label('آخر السندات', 'Latest vouchers') }}">
                    <table>
                        <thead><tr>
                            <th scope="col">{{ $label('رقم السند', 'Voucher no.') }}</th>
                            <th scope="col">{{ $label('النوع', 'Type') }}</th>
                            <th scope="col">{{ $label('الجهة', 'Party') }}</th>
                            <th scope="col">{{ $label('الحساب', 'Account') }}</th>
                            <th scope="col">{{ $label('المبلغ', 'Amount') }} <bdi dir="ltr">(USD)</bdi></th>
                            <th scope="col">{{ $label('التاريخ', 'Date') }}</th>
                            <th scope="col">{{ $label('إرسال للبنك', 'Send to bank') }}</th>
                        </tr></thead>
                        <tbody>
                        @forelse($latestVouchers as $voucher)
                            <tr>
                                <td><bdi dir="ltr">{{ $voucher['number'] ?? '—' }}</bdi></td>
                                <td><span class="badge {{ $voucher['type'] }}">{{ $operations[$voucher['type']][1] }}</span></td>
                                <td>{{ $voucher['party'] ?? '—' }}</td>
                                <td>{{ $bankName }}</td>
                                <td><bdi dir="ltr">{{ $money($voucher['amount']) }}</bdi></td>
                                <td><bdi dir="ltr">{{ ($voucher['date'] ?? $voucher['created'])?->toDateString() ?? '—' }}</bdi></td>
                                <td><button type="button" class="whatsapp" disabled title="{{ $label('ميزة الإرسال للبنك غير متاحة', 'Sending to the bank is unavailable') }}">{{ $label('واتساب', 'WhatsApp') }}</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="7">{{ $label('ماكو سندات بهذا الحساب بعد.', 'This account has no vouchers yet.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
</div>
@endsection
