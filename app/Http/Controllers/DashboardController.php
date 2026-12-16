<?php

namespace App\Http\Controllers;

use App\Models\Cashbox;
use App\Models\CashboxLog;
use App\Models\Company;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Dashboard الشركة
    |--------------------------------------------------------------------------
    */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'super_admin') {
            return redirect('/admin/dashboard');
        }

        if ($user->company?->isKudia() && $user->company->hasFeature('kudia_factory')) {
            return redirect()->route('kudia.index');
        }

        $banks = Cashbox::operational()->where('company_id', $user->company_id)
            ->where('account_type', 'bank');
        $bank = (clone $banks)->where('name', 'راغبة خاتون')->orderBy('id')->first()
            ?? (clone $banks)->where('bank_name', 'راغبة خاتون')->orderBy('id')->first();
        $kudiaNames = ['Kudia', 'كوديا'];
        $kudiaBank = (clone $banks)->whereIn('name', $kudiaNames)->orderBy('id')->first()
            ?? (clone $banks)->whereIn('bank_name', $kudiaNames)->orderBy('id')->first();

        $bankAccounts = (clone $banks)->orderBy('name')->get();
        $selectedBank = $bankAccounts->firstWhere('id', $request->integer('cashbox_id'));
        $bank = $selectedBank ?? $bank ?? $bankAccounts->first();

        $account = fn ($query) => $query->where('company_id', $user->company_id)
            ->where('cashbox_id', $bank?->id);
        $receipts = $account(Receipt::active());
        $payments = $account(Payment::active());
        $direct = $account(CashboxLog::query())->whereIn('type', ['إيداع مباشر', 'سحب مباشر']);
        if (! $bank) {
            foreach ([$receipts, $payments, $direct] as $query) {
                $query->whereRaw('1 = 0');
            }
        }

        $directMovements = $direct->get(['type', 'amount', 'transaction_date', 'created_at']);
        $deposits = $directMovements->where('type', 'إيداع مباشر');
        $withdrawals = $directMovements->where('type', 'سحب مباشر');
        $movementDate = fn ($movement) => $movement->transaction_date ?? $movement->created_at;
        $today = today();
        $onToday = fn ($movement) => $movementDate($movement)->isSameDay($today);

        $totalReceipts = $receipts->sum('amount') + $deposits->sum('amount');
        $totalPayments = $payments->sum('amount') + $withdrawals->sum('amount');
        $todayReceipts = (clone $receipts)->whereDate('receipt_date', $today)->sum('amount')
            + $deposits->filter($onToday)->sum('amount');
        $todayPayments = (clone $payments)->whereDate('payment_date', $today)->sum('amount')
            + $withdrawals->filter($onToday)->sum('amount');

        $months = ['كانون الثاني', 'شباط', 'آذار', 'نيسان', 'أيار', 'حزيران',
            'تموز', 'آب', 'أيلول', 'تشرين الأول', 'تشرين الثاني', 'كانون الأول'];
        $cashFlow = collect(range(5, 0))->map(function ($offset) use ($today, $months, $receipts, $payments, $deposits, $withdrawals, $movementDate) {
            $start = $today->copy()->startOfMonth()->subMonths($offset);
            $end = $start->copy()->endOfMonth()->toDateString();
            $dates = [$start->toDateString(), $end];
            $inMonth = fn ($movement) => $movementDate($movement)->isSameMonth($start);

            return [
                'label' => $months[$start->month - 1],
                'incoming' => (clone $receipts)->whereBetween('receipt_date', $dates)->sum('amount')
                    + $deposits->filter($inMonth)->sum('amount'),
                'outgoing' => (clone $payments)->whereBetween('payment_date', $dates)->sum('amount')
                    + $withdrawals->filter($inMonth)->sum('amount'),
            ];
        });

        $latest = fn ($query) => (clone $query)->latest()->orderByDesc('id')->limit(10);
        $latestVouchers = $latest($receipts)->with(['customer', 'supplier'])->get()->toBase()
            ->map(fn ($receipt) => [
                'type' => 'receipt', 'number' => $receipt->receipt_no, 'party' => $receipt->party?->name,
                'amount' => $receipt->amount, 'date' => $receipt->receipt_date, 'created' => $receipt->created_at,
            ])
            ->concat($latest($payments)->with(['customer', 'supplier'])->get()->map(fn ($payment) => [
                'type' => 'payment', 'number' => $payment->payment_no, 'party' => $payment->party?->name,
                'amount' => $payment->amount, 'date' => $payment->payment_date, 'created' => $payment->created_at,
            ]))
            ->concat($latest($direct)->get()->map(fn ($movement) => [
                'type' => $movement->type === 'إيداع مباشر' ? 'deposit' : 'withdrawal',
                'number' => $movement->reference_no, 'party' => $movement->person_name,
                'amount' => $movement->amount, 'date' => $movementDate($movement), 'created' => $movement->created_at,
            ]))
            ->sortByDesc('created')->take(10)->values();

        return view('dashboard', [
            'bank' => $bank,
            'bankAccounts' => $bankAccounts,
            'kudiaBank' => $kudiaBank,
            'balance' => $bank ? (float) $bank->balance : null,
            'totalReceipts' => $totalReceipts,
            'totalPayments' => $totalPayments,
            'netMovement' => $totalReceipts - $totalPayments,
            'todayReceipts' => $todayReceipts,
            'todayPayments' => $todayPayments,
            'receiptsCount' => $receipts->count(),
            'paymentsCount' => $payments->count(),
            'directDepositsCount' => $deposits->count(),
            'directWithdrawalsCount' => $withdrawals->count(),
            'cashFlow' => $cashFlow,
            'latestVouchers' => $latestVouchers,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Dashboard مالك النظام
    |--------------------------------------------------------------------------
    */
    public function superAdmin()
    {
        $user = auth()->user();

        if ($user->role !== 'super_admin') {
            abort(403, __('غير مسموح بالدخول إلى لوحة مالك النظام'));
        }

        /*
        |--------------------------------------------------------------------------
        | الشركات
        |--------------------------------------------------------------------------
        */

        $companiesCount = Company::count();

        $activeCompanies = Company::where('status', 'active')
            ->count();

        $inactiveCompanies = Company::where('status', 'inactive')
            ->count();

        $expiredCompanies = Company::where(function ($query) {

            $query->where('status', 'expired')
                ->orWhereDate('subscription_end', '<', now());

        })->count();

        /*
        |--------------------------------------------------------------------------
        | الاشتراكات القريبة من الانتهاء
        |--------------------------------------------------------------------------
        */

        $today = now()->startOfDay();

        $next7Days = now()
            ->copy()
            ->addDays(7)
            ->endOfDay();

        $endingSoonCompanies = Company::where('status', 'active')
            ->whereNotNull('subscription_end')
            ->whereBetween('subscription_end', [
                $today,
                $next7Days,
            ])
            ->orderBy('subscription_end')
            ->get();

        /*
        |--------------------------------------------------------------------------
        | المستخدمون
        |--------------------------------------------------------------------------
        */

        $usersCount = User::where('role', '!=', 'super_admin')
            ->count();

        $adminsCount = User::where('role', 'admin')
            ->count();

        /*
        |--------------------------------------------------------------------------
        | أحدث الشركات
        |--------------------------------------------------------------------------
        */

        $latestCompanies = Company::withCount('users')
            ->latest()
            ->take(8)
            ->get();

        /*
        |--------------------------------------------------------------------------
        | إرسال البيانات للوحة مالك النظام
        |--------------------------------------------------------------------------
        */

        return view('dashboard_super_admin', [

            'companiesCount' => $companiesCount,

            'activeCompanies' => $activeCompanies,

            'inactiveCompanies' => $inactiveCompanies,

            'expiredCompanies' => $expiredCompanies,

            'endingSoonCount' => $endingSoonCompanies->count(),

            'endingSoonCompanies' => $endingSoonCompanies,

            'usersCount' => $usersCount,

            'adminsCount' => $adminsCount,

            'latestCompanies' => $latestCompanies,
        ]);
    }
}
