<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>لوحة التحكم | نظام الوليد</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alexandria:wght@300..700&family=Josefin+Sans:wght@700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
    <script src="{{ asset('js/dashboard.js') }}" defer></script>
</head>
<body>
@php
    $user = auth()->user();
    $canManage = in_array($user->role, ['admin', 'accountant'], true);
    $canAccessParties = in_array($user->role, ['admin', 'data_entry'], true);
    $company = $user->company;
    $modules = $canManage ? array_filter(
        ['inventory', 'sales', 'purchases', 'payroll', 'projects', 'installments'],
        fn ($module) => $company?->hasFeature($module)
    ) : [];
    $hasAttachments = $canManage && $company?->hasFeature('voucher_attachments');
    $english = app()->isLocale('en');
    $label = fn ($arabic, $englishText) => $english ? $englishText : $arabic;
    $logo = asset('images/kudia.png');
    $statement = $canManage && $bank ? route('banks.statement', $bank) : null;
    $bankName = 'راغبة خاتون';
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

<aside class="sidebar">
    <a class="brand" href="{{ url('/dashboard') }}">
        <img src="{{ $logo }}" width="62" alt="">
        <span dir="ltr"><strong>AL WALEED</strong><small>ACCOUNTS &amp; BUSINESS</small></span>
    </a>
    <details class="mobile-navigation">
        <summary>{{ $label('القائمة الرئيسية', 'Main menu') }}</summary>
    </details>
    <nav class="navigation" aria-label="{{ $label('القائمة الرئيسية', 'Main menu') }}">
        <section>
            <h2>{{ $label('الرئيسية', 'Home') }}</h2>
            <a href="{{ url('/dashboard') }}" aria-current="page">{{ $label('لوحة التحكم', 'Dashboard') }}</a>
        </section>
        @if($canManage)
            <section>
                <h2>{{ $label('المالية', 'Finance') }}</h2>
                <a href="{{ url('/cashbox') }}">{{ __('messages.cashbox') }}</a>
                <a href="{{ url('/receipts') }}">{{ $label('سندات القبض', 'Receipts') }}</a>
                <a href="{{ url('/payments') }}">{{ $label('سندات الصرف', 'Payments') }}</a>
                <a href="{{ url('/reports') }}">{{ $label('التقارير', 'Reports') }}</a>
            </section>
            <section>
                <h2>{{ $label('البنوك', 'Banks') }}</h2>
                <a href="{{ route('banks.index') }}">{{ $label('إدارة البنوك', 'Manage banks') }}</a>
                @if($statement)
                    <a href="{{ $statement }}">{{ $bankName }}</a>
                @else
                    <span>{{ $bankName }}</span>
                @endif
                @if($kudiaBank)
                    <a href="{{ route('banks.statement', $kudiaBank) }}" dir="ltr">Kudia</a>
                @else
                    <span dir="ltr">Kudia</span>
                @endif
            </section>
        @endif
        <section>
            <h2>{{ $label('الشركات', 'Companies') }}</h2>
            @if($company?->hasFeature('kudia_factory') && ($canManage || $user->role === 'data_entry'))
                <a href="{{ route('kudia.index') }}">{{ $label('مصنع كوديا', 'Kudia Factory') }}</a>
                <a href="{{ route('kudia.customers.index') }}">{{ $label('زبائن كوديا', 'Kudia customers') }}</a>
                @if($canManage)
                    <a href="{{ route('kudia.receipts.index') }}">{{ $label('سندات قبض كوديا', 'Kudia receipts') }}</a>
                    <a href="{{ route('kudia.payments.index') }}">{{ $label('سندات صرف كوديا', 'Kudia payments') }}</a>
                @endif
            @else
                <span>{{ $label('مصنع كوديا', 'Kudia Factory') }}</span>
            @endif
        </section>
        @if($canAccessParties)
            <section>
                <h2>{{ $label('العملاء', 'Clients') }}</h2>
                <a href="{{ url('/customers') }}">{{ $label('الزبائن', 'Customers') }}</a>
                <a href="{{ url('/suppliers') }}">{{ $label('الموردين', 'Suppliers') }}</a>
            </section>
        @endif
        @can('sippar.daily_accounts.view')
            <section>
                <h2>{{ $label('أضواء سيبار', 'Sippar') }}</h2>
                <a href="{{ route('sippar.daily-accounts.index') }}">{{ $label('الحسابات اليومية', 'Daily accounts') }}</a>
            </section>
        @endcan
        @if($modules || $hasAttachments)
            <section>
                <h2>{{ $label('وحدات البرنامج', 'Business modules') }}</h2>
                @foreach($modules as $module)
                    <a href="{{ url('/modules/'.$module) }}">{{ __(config('features.modules.'.$module.'.name')) }}</a>
                @endforeach
                @if($hasAttachments)
                    <a href="{{ url('/voucher-attachments') }}">{{ __('messages.feature_voucher_attachments') }}</a>
                @endif
            </section>
        @endif
        @if($user->role === 'admin')
            <section>
                <h2>{{ __('messages.company_management') }}</h2>
                <a href="{{ url('/users') }}">{{ __('messages.users') }}</a>
                <a href="{{ url('/activity-logs') }}">{{ __('messages.activity_logs') }}</a>
                <a href="{{ url('/settings') }}">{{ __('messages.settings') }}</a>
                <a href="{{ route('external-invoices.index') }}">{{ __('messages.external_invoices') }}</a>
            </section>
        @endif
    </nav>
    <div class="user-card">
        <span class="avatar" aria-hidden="true">{{ mb_substr($user->name, 0, 1) }}</span>
        <div><strong>{{ $user->name }}</strong><small class="incoming">● {{ $label('متصل الآن', 'Online') }}</small></div>
        <form class="logout" method="post" action="{{ url('/logout') }}">
            @csrf
            <button type="submit" aria-label="{{ $label('تسجيل الخروج', 'Sign out') }}" title="{{ $label('تسجيل الخروج', 'Sign out') }}">
                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M10 4H5v16h5m4-12 4 4-4 4m-5-4h9" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        </form>
    </div>
</aside>

<div class="dashboard">
    <header class="topbar">
        <div class="breadcrumb"><span>{{ $label('نظام الوليد', 'Al Waleed') }}</span><span aria-hidden="true">/</span><strong>{{ $bankName }}</strong></div>
        <div class="header-tools">
            <form role="search" method="get" action="{{ route('search.index') }}">
                <button aria-label="{{ $label('بحث', 'Search') }}"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6"/><path d="m15 15 5 5" stroke-linecap="round"/></svg></button>
                <input name="q" type="search" aria-label="{{ $label('بحث', 'Search') }}" placeholder="{{ $label('بحث', 'Search') }}">
            </form>
            <a class="tool" href="{{ url('/language/'.($english ? 'ar' : 'en')) }}">{{ $english ? 'AR' : 'EN' }}</a>
            <div class="notifications" data-notifications data-list-url="{{ route('notifications.index', [], false) }}"
                data-read-url="{{ route('notifications.read-all', [], false) }}"
                data-poll-ms="{{ config('notifications.poll_seconds', 20) * 1000 }}"
                data-empty="{{ __('messages.no_notifications') }}" data-error="{{ $label('تعذّر تحديث الإشعارات', 'Could not update notifications') }}">
                <button class="tool bell" type="button" aria-label="{{ __('messages.notifications') }}" aria-expanded="false" aria-controls="notification-panel">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <bdi class="unread-count" dir="ltr" hidden></bdi>
                </button>
                <div class="notification-panel card" id="notification-panel" hidden>
                    <h2>{{ __('messages.notifications') }}</h2>
                    <div class="notification-list" aria-live="polite"></div>
                </div>
            </div>
        </div>
    </header>

    <main>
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
                    <p>{{ $label('حساب راغبة خاتون غير متاح لهذه الشركة.', 'This bank account is unavailable for your company.') }}</p>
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
                    <h2>{{ $label('عمليات راغبة خاتون', 'Raghiba Khatoun transactions') }}</h2>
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
    </main>
</div>
</body>
</html>
