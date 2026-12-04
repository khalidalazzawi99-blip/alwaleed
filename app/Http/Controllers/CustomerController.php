<?php

namespace App\Http\Controllers;

use App\Exports\ArrayExport;
use App\Models\Customer;
use App\Models\ExternalInvoice;
use App\Models\PartyDebtTransaction;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Setting;
use App\Services\CustomerBalanceService;
use App\Services\DocumentExportService;
use App\Services\KudiaInvoiceService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $companyId = auth()->user()->company_id;
        $debtsOnly = $request->boolean('debts_only');
        $customers = $this->customersWithBalances($companyId);

        if ($debtsOnly) {
            $customers = $customers->filter(fn (Customer $customer) => $customer->remaining_amount > 0)->values();
        }

        return view('customers.index', compact('customers', 'debtsOnly'));
    }

    public function debtorsPdf(Request $request, DocumentExportService $exports)
    {
        $selection = $request->validate([
            'customer_ids' => ['required', 'array', 'min:1'],
            'customer_ids.*' => ['required', 'integer', 'min:1'],
        ]);

        $companyId = auth()->user()->company_id;
        $customers = $this->customersWithBalances($companyId, $selection['customer_ids'])
            ->filter(fn (Customer $customer) => $customer->remaining_amount > 0)
            ->sortByDesc('remaining_amount')
            ->values();
        $currency = Setting::where('company_id', $companyId)->value('currency') ?: 'IQD';

        return $exports->pdf('customers.debtors-pdf', [
            'companyId' => $companyId,
            'customers' => $customers,
            'currency' => $currency,
            'totalOutstanding' => $customers->sum('remaining_amount'),
        ], 'customers-outstanding-balances-'.now()->format('Ymd').'.pdf');
    }

    private function customersWithBalances(int $companyId, ?array $customerIds = null)
    {
        $customers = Customer::where('company_id', $companyId)->forAccountGroup(Customer::requestAccountGroup())
            ->when($customerIds !== null, fn ($query) => $query->whereKey($customerIds))
            ->withSum(['receipts as total_received' => fn ($query) => $query->where('company_id', $companyId)->where('status', 'active')], 'amount')
            ->withSum(['payments as total_paid' => fn ($query) => $query->where('company_id', $companyId)->where('status', 'active')], 'amount')
            ->withSum(['externalInvoices as total_invoiced' => fn ($query) => $query->where('company_id', $companyId)->where('status', '!=', 'cancelled')], 'amount')
            ->withSum(['debtTransactions as total_borrowed' => fn ($query) => $query->where('company_id', $companyId)->where('type', 'borrowing')], 'amount')
            ->withSum(['debtTransactions as total_debt_paid' => fn ($query) => $query->where('company_id', $companyId)->where('type', 'debt_payment')], 'amount')
            ->latest()
            ->get();

        $customers->each(function (Customer $customer) {
            $customer->remaining_amount = round((float) $customer->total_invoiced + (float) $customer->total_borrowed
                + (float) $customer->total_paid - (float) $customer->total_received - (float) $customer->total_debt_paid, 2);
            $customer->paid_amount = round((float) $customer->total_received + (float) $customer->total_debt_paid, 2);
        });

        return $customers;
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        Customer::create([
            'company_id' => auth()->user()->company_id,
            'account_group' => Customer::requestAccountGroup(),
            'name' => $request->name,
            'phone' => $request->phone,
            'company_name' => $request->company_name,
            'address' => $request->address,
            'notes' => $request->notes,
        ]);

        return redirect('/customers')
            ->with('success', __('تم إضافة الزبون بنجاح'));
    }

    public function show(Request $request, Customer $customer)
    {
        $this->ensureCustomerBelongsToCompany($customer);
        $data = $this->statementData($request, $customer);
        $data['externalInvoicesPage'] = ExternalInvoice::where('company_id', $customer->company_id)
            ->where('customer_id', $customer->id)->latest('invoice_date')->latest('id')->paginate(15)->withQueryString();

        return view('customers.show', $data);
    }

    public function destroy(Customer $customer)
    {
        $this->ensureCustomerBelongsToCompany($customer);

        $customer->delete();

        return redirect('/customers')
            ->with('success', __('تم حذف الزبون بنجاح'));
    }

    public function edit(Customer $customer)
    {
        $this->ensureCustomerBelongsToCompany($customer);

        return view('customers.edit', compact('customer'));
    }

    public function update(Request $request, Customer $customer)
    {
        $this->ensureCustomerBelongsToCompany($customer);
        $customer->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]));

        return redirect(request()->routeIs('kudia.*') ? '/kudia/customers' : '/customers')->with('success', __('تم تعديل بيانات الزبون بنجاح'));
    }

    public function print(Request $request, Customer $customer)
    {
        $this->ensureCustomerBelongsToCompany($customer);

        return view($customer->account_group === Customer::GROUP_KUDIA ? 'kudia.statement' : 'customers.print', $this->statementData($request, $customer));
    }

    public function pdf(Request $request, Customer $customer, DocumentExportService $exports)
    {
        $this->ensureCustomerBelongsToCompany($customer);
        $data = $this->statementData($request, $customer);

        $factory = $customer->account_group === Customer::GROUP_KUDIA;

        return $exports->pdf($factory ? 'kudia.statement' : 'customers.print', $data, 'customer-statement-'.$customer->id.'.pdf', showSystemFooter: ! $factory);
    }

    public function excel(Request $request, Customer $customer)
    {
        $this->ensureCustomerBelongsToCompany($customer);
        $data = $this->statementData($request, $customer);

        return Excel::download($this->statementExport($data), 'customer-statement-'.$customer->id.'.xlsx');
    }

    private function statementData(Request $request, Customer $customer): array
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $receipts = Receipt::active()->where('company_id', $customer->company_id)
            ->where('customer_id', $customer->id)
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->whereDate('receipt_date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->whereDate('receipt_date', '<=', $date))
            ->orderBy('receipt_date')
            ->orderBy('id')
            ->get();

        $payments = Payment::active()->where('company_id', $customer->company_id)
            ->where('customer_id', $customer->id)
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->whereDate('payment_date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->whereDate('payment_date', '<=', $date))
            ->get();

        $debtTransactions = PartyDebtTransaction::where('company_id', $customer->company_id)
            ->where('customer_id', $customer->id)
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->whereDate('transaction_date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->whereDate('transaction_date', '<=', $date))
            ->get();

        $externalInvoices = ExternalInvoice::where('company_id', $customer->company_id)->where('customer_id', $customer->id)
            ->where('status', '!=', 'cancelled')
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->whereDate('invoice_date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->whereDate('invoice_date', '<=', $date))
            ->orderBy('invoice_date')->orderBy('id')->get();
        $totalInvoices = (float) $externalInvoices->sum('amount');

        $openingBalance = ! empty($filters['from'])
            ? app(CustomerBalanceService::class)->calculate($customer, $filters['from'])['currentBalance']
            : 0.0;
        $runningBalance = $openingBalance;
        $movements = $externalInvoices->map(fn (ExternalInvoice $invoice) => (object) [
            'number' => $invoice->invoice_no,
            'date' => $invoice->invoice_date->toDateString(),
            'sort_id' => $invoice->id,
            'sort_order' => 0,
            'resource' => 'invoice',
            'resource_id' => $invoice->id,
            'type' => __('فاتورة'),
            'description' => collect($invoice->payload['items'] ?? [])->filter(fn ($item) => is_array($item))
                ->map(fn ($item) => trim(($item['description'] ?? '').' '.($item['details'] ?? '')))
                ->filter()->implode(" +\n") ?: ($invoice->invoice_name ?: 'Invoice'),
            'invoiced' => (float) $invoice->amount,
            'received' => 0,
            'paid' => 0,
            'notes' => null,
        ])->concat($receipts->map(fn (Receipt $receipt) => (object) [
            'number' => $receipt->receipt_no,
            'date' => date('Y-m-d', strtotime($receipt->receipt_date)),
            'sort_id' => $receipt->id,
            'sort_order' => 1,
            'resource' => 'receipt',
            'resource_id' => $receipt->id,
            'type' => __('قبض'),
            'invoiced' => 0,
            'received' => (float) $receipt->amount,
            'paid' => 0,
            'notes' => $receipt->notes,
        ]))->concat($payments->map(fn (Payment $payment) => (object) [
            'number' => $payment->payment_no,
            'date' => date('Y-m-d', strtotime($payment->payment_date)),
            'sort_id' => $payment->id,
            'sort_order' => 2,
            'resource' => 'payment',
            'resource_id' => $payment->id,
            'type' => __('صرف'),
            'invoiced' => 0,
            'received' => 0,
            'paid' => (float) $payment->amount,
            'notes' => $payment->notes,
        ]))->concat($debtTransactions->map(fn (PartyDebtTransaction $transaction) => (object) [
            'number' => 'DEBT-'.$transaction->id,
            'date' => $transaction->transaction_date->toDateString(),
            'sort_id' => $transaction->id,
            'sort_order' => 3,
            'resource' => 'debt',
            'resource_id' => $transaction->id,
            'type' => $transaction->type === 'borrowing' ? 'استدانة' : 'سداد ديون',
            'invoiced' => $transaction->type === 'borrowing' ? (float) $transaction->amount : 0,
            'received' => $transaction->type === 'debt_payment' ? (float) $transaction->amount : 0,
            'paid' => 0,
            'notes' => $transaction->notes,
        ]))->sortBy(fn ($movement) => $movement->date.'-'.$movement->sort_order.'-'.str_pad($movement->sort_id, 12, '0', STR_PAD_LEFT))->values()
            ->map(function ($movement) use (&$runningBalance) {
                $runningBalance = round($runningBalance + $movement->invoiced + $movement->paid - $movement->received, 2);
                $movement->balance = $runningBalance;

                return $movement;
            });

        return [
            'customer' => $customer,
            'receipts' => $receipts,
            'payments' => $payments,
            'movements' => $movements,
            'totalReceived' => $receipts->sum('amount') + $debtTransactions->where('type', 'debt_payment')->sum('amount'),
            'totalPaid' => $payments->sum('amount'),
            'totalInvoiced' => $totalInvoices + $debtTransactions->where('type', 'borrowing')->sum('amount'),
            'totalInvoiceAmount' => $totalInvoices,
            'totalBorrowed' => $debtTransactions->where('type', 'borrowing')->sum('amount'),
            'balance' => $runningBalance,
            'openingBalance' => $openingBalance,
            'movementsCount' => $movements->count(),
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
            'companyId' => $customer->company_id,
            'currency' => $customer->account_group === Customer::GROUP_KUDIA
                ? KudiaInvoiceService::CURRENCY
                : (Setting::where('company_id', $customer->company_id)->value('currency') ?: 'IQD'),
        ];
    }

    private function statementExport(array $data): ArrayExport
    {
        $rows = $data['movements']->map(fn ($movement, $index) => [
            $index + 1, $movement->date, $movement->number, $movement->type,
            $movement->invoiced, $movement->received, $movement->paid, $movement->balance, $movement->notes,
        ])->all();

        if ($data['from']) {
            array_unshift($rows, ['', $data['from'], '', __('messages.period_opening_balance'), '', '', '', $data['openingBalance'], '']);
        }

        $rows[] = ['', '', '', __('messages.total'), $data['totalInvoiced'], $data['totalReceived'], $data['totalPaid'], $data['balance'], ''];

        $title = 'كشف حساب الزبون — '.$data['customer']->name;
        if ($data['customer']->account_group === Customer::GROUP_KUDIA) {
            $title .= ' ('.$data['currency'].')';
        }

        return new ArrayExport([
            '#', __('messages.date'), __('messages.reference'), __('messages.movement_type'),
            __('messages.invoiced'), __('messages.received'), __('messages.paid'), __('messages.running_balance'), __('messages.notes'),
        ], $rows, $title, $data['customer']->company_id);
    }

    private function ensureCustomerBelongsToCompany(Customer $customer)
    {
        if ($customer->company_id !== auth()->user()->company_id) {
            abort(403, __('غير مسموح بالوصول إلى هذا الزبون'));
        }
        abort_unless($customer->account_group === Customer::requestAccountGroup(), 404);
    }
}
