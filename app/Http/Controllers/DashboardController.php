<?php

namespace App\Http\Controllers;

use App\Models\Cashbox;
use App\Models\CashboxLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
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
        $user = auth()->user();

        // إذا مالك النظام دخل /dashboard نوديه للوحته الخاصة
        if ($user->role === 'super_admin') {
            return redirect('/admin/dashboard');
        }

        if ($user->company?->isKudia() && $user->company->hasFeature('kudia_factory')) {
            return redirect()->route('kudia.index');
        }

        $companyId = $user->company_id;
        $company = $user->company;
        $currency = Setting::where('company_id', $companyId)->value('currency') ?: 'IQD';
        $lowBalanceThreshold = config('notifications.low_balance_thresholds.'.$currency, 100000);

        /*
        |--------------------------------------------------------------------------
        | الاشتراك
        |--------------------------------------------------------------------------
        */

        $subscriptionDaysLeft = null;

        if ($company && $company->subscription_end) {

            $subscriptionDaysLeft = now()
                ->startOfDay()
                ->diffInDays(
                    Carbon::parse($company->subscription_end)
                        ->startOfDay(),
                    false
                );
        }

        /*
        |--------------------------------------------------------------------------
        | الصندوق
        |--------------------------------------------------------------------------
        */

        $request->validate(['cashbox_id' => ['nullable', 'integer']]);
        $selectedId = $request->filled('cashbox_id') ? $request->integer('cashbox_id') : null;
        $cashboxes = Cashbox::operational()->where('company_id', $companyId)->orderBy('name')->get();
        $selectedCashbox = $cashboxes->firstWhere('id', $selectedId);
        abort_if($selectedId !== null && $selectedCashbox === null, 404);

        $balance = $selectedCashbox ? (float) $selectedCashbox->balance : $cashboxes->sum('balance');
        $receiptsQuery = Receipt::active()->where('company_id', $companyId)
            ->when($selectedCashbox, fn ($query) => $query->where('cashbox_id', $selectedId));
        $paymentsQuery = Payment::active()->where('company_id', $companyId)
            ->when($selectedCashbox, fn ($query) => $query->where('cashbox_id', $selectedId));

        /*
        |--------------------------------------------------------------------------
        | الزبائن والموردين
        |--------------------------------------------------------------------------
        */

        $customers = Customer::where('company_id', $companyId)
            ->count();

        $suppliers = Supplier::where('company_id', $companyId)
            ->count();

        /*
        |--------------------------------------------------------------------------
        | سندات القبض
        |--------------------------------------------------------------------------
        */

        $totalReceipts = $receiptsQuery->sum('amount');

        $receiptsCount = $receiptsQuery->count();

        $latestReceipts = (clone $receiptsQuery)->with(['customer', 'supplier'])
            ->latest()
            ->take(5)
            ->get();

        /*
        |--------------------------------------------------------------------------
        | سندات الصرف
        |--------------------------------------------------------------------------
        */

        $totalPayments = $paymentsQuery->sum('amount');

        $paymentsCount = $paymentsQuery->count();

        $latestPayments = (clone $paymentsQuery)->with(['customer', 'supplier'])
            ->latest()
            ->take(5)
            ->get();

        /*
        |--------------------------------------------------------------------------
        | حركة اليوم
        |--------------------------------------------------------------------------
        */

        $todayReceipts = (clone $receiptsQuery)
            ->whereDate('receipt_date', today())
            ->sum('amount');

        $todayPayments = (clone $paymentsQuery)
            ->whereDate('payment_date', today())
            ->sum('amount');

        $directMovements = CashboxLog::where('company_id', $companyId)
            ->when($selectedCashbox, fn ($query) => $query->where('cashbox_id', $selectedId))
            ->whereIn('type', ['إيداع مباشر', 'سحب مباشر'])
            ->get(['type', 'amount', 'transaction_date', 'created_at']);
        $deposits = $directMovements->where('type', 'إيداع مباشر');
        $withdrawals = $directMovements->where('type', 'سحب مباشر');
        $totalReceipts += $deposits->sum('amount');
        $totalPayments += $withdrawals->sum('amount');
        $directDepositsCount = $deposits->count();
        $directWithdrawalsCount = $withdrawals->count();
        $onDate = fn ($log) => ($log->transaction_date ?? $log->created_at)->toDateString() === today()->toDateString();
        $todayReceipts += $deposits->filter($onDate)->sum('amount');
        $todayPayments += $withdrawals->filter($onDate)->sum('amount');
        $todayNet = $todayReceipts - $todayPayments;

        /*
        |--------------------------------------------------------------------------
        | حركة الشهر الحالي
        |--------------------------------------------------------------------------
        */

        $monthReceipts = (clone $receiptsQuery)
            ->whereYear('receipt_date', now()->year)
            ->whereMonth('receipt_date', now()->month)
            ->sum('amount');

        $monthPayments = (clone $paymentsQuery)
            ->whereYear('payment_date', now()->year)
            ->whereMonth('payment_date', now()->month)
            ->sum('amount');

        $inMonth = fn ($log) => ($log->transaction_date ?? $log->created_at)->format('Y-m') === now()->format('Y-m');
        $monthReceipts += $deposits->filter($inMonth)->sum('amount');
        $monthPayments += $withdrawals->filter($inMonth)->sum('amount');
        $monthNet = $monthReceipts - $monthPayments;

        /*
        |--------------------------------------------------------------------------
        | صافي الحركة
        |--------------------------------------------------------------------------
        */

        $netMovement = $totalReceipts - $totalPayments;

        /*
        |--------------------------------------------------------------------------
        | عدد مستخدمي الشركة
        |--------------------------------------------------------------------------
        */

        $companyUsersCount = User::where('company_id', $companyId)
            ->count();

        /*
        |--------------------------------------------------------------------------
        | إرسال البيانات
        |--------------------------------------------------------------------------
        */

        return view('dashboard', [
            'cashboxes' => $cashboxes,
            'selectedCashbox' => $selectedCashbox,
            'directDepositsCount' => $directDepositsCount,
            'directWithdrawalsCount' => $directWithdrawalsCount,

            'company' => $company,

            'subscriptionDaysLeft' => $subscriptionDaysLeft,

            'customers' => $customers,

            'suppliers' => $suppliers,

            'balance' => $balance,

            'lowBalanceThreshold' => $lowBalanceThreshold,

            'totalReceipts' => $totalReceipts,

            'totalPayments' => $totalPayments,

            'receiptsCount' => $receiptsCount,

            'paymentsCount' => $paymentsCount,

            'latestReceipts' => $latestReceipts,

            'latestPayments' => $latestPayments,

            'todayReceipts' => $todayReceipts,

            'todayPayments' => $todayPayments,

            'todayNet' => $todayNet,

            'monthReceipts' => $monthReceipts,

            'monthPayments' => $monthPayments,

            'monthNet' => $monthNet,

            'netMovement' => $netMovement,

            'companyUsersCount' => $companyUsersCount,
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
