<?php

namespace Tests\Feature;

use App\Models\{Cashbox, CashboxLog, Company, Customer, Receipt, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BankAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_bank_can_be_created_edited_and_selected_without_multiple_cashboxes_feature(): void
    {
        [$company, $user, $customer, $cash] = $this->records();
        $this->actingAs($user)->get('/banks')->assertOk()->assertSee('إضافة بنك');
        $this->actingAs($user)->post('/banks', [
            'name' => 'مصرف الرافدين', 'account_number' => 'IQ123', 'balance' => 1000,
            'account_type' => 'cash', 'customer_ids' => [$customer->id],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $bank = Cashbox::where('account_type', 'bank')->sole();
        $this->assertSame($company->id, $bank->company_id);
        $this->assertSame('مصرف الرافدين', $bank->bank_name);
        $this->assertTrue($bank->customers->contains($customer));
        $this->actingAs($user)->get('/cashbox')->assertOk()->assertSee('مصرف الرافدين')
            ->assertDontSee('إيداع مباشر')->assertDontSee('سحب مباشر');
        $this->actingAs($user)->get('/banks')->assertOk()->assertViewHas('balance', 1000)
            ->assertViewHas('cashboxes', fn ($accounts) => $accounts->count() === 1 && $accounts->first()->id === $bank->id);
        $this->actingAs($user)->get('/receipts?cashbox_id='.$bank->id)->assertOk()
            ->assertSee('مصرف الرافدين')->assertSee('IQ123')->assertSee('الصندوق / البنك');
        $this->actingAs($user)->put('/banks/'.$bank->id, [
            'name' => 'مصرف الرافدين الجديد', 'account_number' => 'IQ456',
            'balance' => 99999, 'is_active' => 1, 'customer_ids' => [$customer->id],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1000.0, (float) $bank->fresh()->balance);
        $this->assertSame('IQ456', $bank->fresh()->account_number);
        $this->actingAs($user)->put('/banks/'.$cash->id, ['name' => 'Invalid'])->assertNotFound();
    }

    public function test_bank_receipt_lifecycle_updates_only_the_selected_account(): void
    {
        [$company, $user, $customer, $cash] = $this->records();
        $bank = $this->bank($company);
        $data = ['receipt_date' => now()->toDateString(), 'party_type' => 'customer',
            'party_id' => $customer->id, 'cashbox_id' => $bank->id, 'amount' => 250.25];
        $this->actingAs($user)->post('/receipts', $data)->assertRedirect('/receipts');
        $receipt = Receipt::sole();
        $this->assertSame(1250.25, (float) $bank->fresh()->balance);
        $this->assertSame(100.0, (float) $cash->fresh()->balance);
        $this->actingAs($user)->get('/cashbox?cashbox_id='.$bank->id)->assertOk()
            ->assertViewHas('totalReceipts', 250.25)->assertSee($bank->name);
        $this->actingAs($user)->get('/receipts/'.$receipt->id.'/edit')->assertOk()->assertSee($bank->name);
        $this->actingAs($user)->put('/receipts/'.$receipt->id, array_replace($data, [
            'cashbox_id' => $cash->id, 'amount' => 300,
        ]))->assertRedirect('/receipts');
        $this->assertSame(1000.0, (float) $bank->fresh()->balance);
        $this->assertSame(400.0, (float) $cash->fresh()->balance);
        $this->actingAs($user)->delete('/receipts/'.$receipt->id)->assertRedirect('/receipts');
        $this->assertSame(100.0, (float) $cash->fresh()->balance);
        $this->assertSame(1000.0, (float) $bank->fresh()->balance);
    }

    public function test_deposits_withdrawals_and_linked_vouchers_are_counted_once(): void
    {
        [$company, $user, $customer, $cash] = $this->records();
        $bank = $this->bank($company);
        $bank->customers()->attach($customer);
        foreach ([
            ['type' => 'deposit', 'amount' => 80],
            ['type' => 'withdrawal', 'amount' => 30],
            ['type' => 'deposit', 'amount' => 25, 'customer_id' => $customer->id],
            ['type' => 'withdrawal', 'amount' => 10, 'customer_id' => $customer->id],
        ] as $data) {
            $this->actingAs($user)->post('/banks/'.$bank->id.'/transactions', $data)
                ->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame(1065.0, (float) $bank->fresh()->balance);
        $this->assertSame(100.0, (float) $cash->fresh()->balance);
        $this->assertSame(4, CashboxLog::where('cashbox_id', $bank->id)->distinct()->count('reference_no'));
        $this->actingAs($user)->get('/banks?cashbox_id='.$bank->id)->assertOk()
            ->assertViewHas('totalReceipts', 105)->assertViewHas('totalPayments', 40)
            ->assertDontSee('إيداع مباشر')->assertDontSee('سحب مباشر')
            ->assertViewHas('cashboxLogs', fn ($logs) => $logs->count() === 2);
    }

    public function test_transaction_dates_are_used_in_statements_and_linked_vouchers(): void
    {
        [$company, $user, $customer] = $this->records();
        $bank = $this->bank($company);
        $bank->customers()->attach($customer);
        foreach (['deposit', 'withdrawal'] as $type) {
            foreach ([null, $customer->id] as $customerId) {
                $this->actingAs($user)->post('/banks/'.$bank->id.'/transactions', [
                    'type' => $type, 'amount' => 10, 'transaction_date' => '2025-12-15',
                    'customer_id' => $customerId,
                ])->assertRedirect()->assertSessionHasNoErrors();
            }
        }
        $this->assertSame(4, CashboxLog::whereDate('transaction_date', '2025-12-15')->count());
        $this->assertSame(1, Receipt::where('cashbox_id', $bank->id)->whereDate('receipt_date', '2025-12-15')->count());
        $this->assertSame(1, \App\Models\Payment::where('cashbox_id', $bank->id)->whereDate('payment_date', '2025-12-15')->count());
        $this->actingAs($user)->get('/banks/'.$bank->id.'/statement?from=2025-12-15&to=2025-12-15')
            ->assertOk()->assertSee('2025-12-15')
            ->assertViewHas('movements', fn ($rows) => $rows->count() === 4);
        $this->actingAs($user)->post('/banks/'.$bank->id.'/transactions', [
            'type' => 'deposit', 'amount' => 10, 'transaction_date' => '2025-02-30',
        ])->assertSessionHasErrors('transaction_date');
        $this->assertSame(1000.0, (float) $bank->fresh()->balance);
    }

    public function test_dashboard_only_shows_the_raghiba_khatoun_bank_and_counts_its_movements_once(): void
    {
        [$company, $user, $customer] = $this->records();
        $bank = $this->bank($company);
        $bank->update(['name' => 'راغبة خاتون']);
        $bank->customers()->attach($customer);
        $kudia = $this->bank($company);
        $kudia->update(['name' => 'Kudia']);
        $this->actingAs($user);
        foreach ([
            ['type' => 'deposit', 'amount' => 80],
            ['type' => 'withdrawal', 'amount' => 30],
            ['type' => 'deposit', 'amount' => 25, 'customer_id' => $customer->id],
            ['type' => 'withdrawal', 'amount' => 10, 'customer_id' => $customer->id],
            ['type' => 'deposit', 'amount' => 50, 'transaction_date' => now()->subMonthNoOverflow()->toDateString()],
        ] as $data) {
            $this->post('/banks/'.$bank->id.'/transactions', $data)->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post('/banks/'.$kudia->id.'/transactions', [
            'type' => 'deposit', 'amount' => 500,
        ])->assertRedirect()->assertSessionHasNoErrors();

        [$otherCompany] = $this->records('OTHER');
        $foreignBank = $this->bank($otherCompany);
        $foreignBank->update(['name' => 'راغبة خاتون']);
        CashboxLog::create(['company_id' => $otherCompany->id, 'cashbox_id' => $foreignBank->id,
            'type' => 'إيداع مباشر', 'amount' => 900, 'balance_after' => 1900]);

        foreach (['/dashboard', '/dashboard?cashbox_id='.$foreignBank->id] as $url) {
            $this->get($url)->assertOk()
                ->assertViewHas('bank', fn ($account) => $account->is($bank))
                ->assertViewHas('balance', 1115.0)
                ->assertViewHas('totalReceipts', 155)->assertViewHas('totalPayments', 40)
                ->assertViewHas('netMovement', 115)
                ->assertViewHas('todayReceipts', 105)->assertViewHas('todayPayments', 40)
                ->assertViewHas('cashFlow', fn ($months) => $months->count() === 6
                    && $months[4]['incoming'] == 50 && $months[5]['incoming'] == 105
                    && $months[5]['outgoing'] == 40)
                ->assertViewHas('directDepositsCount', 2)->assertViewHas('directWithdrawalsCount', 1)
                ->assertViewHas('latestVouchers', fn ($vouchers) => $vouchers->count() === 5);
        }

        $this->get('/dashboard?cashbox_id='.$kudia->id)->assertOk()
            ->assertViewHas('bank', fn ($account) => $account->is($kudia))
            ->assertViewHas('totalReceipts', 500)
            ->assertViewHas('latestVouchers', fn ($vouchers) => $vouchers->count() === 1);

        $bank->delete();
        $this->get('/dashboard')->assertOk()
            ->assertViewHas('bank', fn ($account) => $account->is($kudia));
        $kudia->delete();
        $this->get('/dashboard')->assertOk()->assertViewHas('balance', null)
            ->assertViewHas('latestVouchers', fn ($vouchers) => $vouchers->isEmpty());
    }

    public function test_invalid_and_foreign_account_operations_do_not_change_balances(): void
    {
        [$company, $user, $customer] = $this->records();
        [$other, , $foreignCustomer] = $this->records('OTHER');
        $bank = $this->bank($company);
        $foreign = $this->bank($other);
        $this->actingAs($user)->get('/banks')->assertOk()
            ->assertViewHas('cashboxes', fn ($accounts) => $accounts->count() === 1);
        $this->actingAs($user)->get('/cashbox?cashbox_id='.$foreign->id)->assertNotFound();
        $this->actingAs($user)->put('/banks/'.$foreign->id, ['name' => 'Changed'])->assertNotFound();
        $this->actingAs($user)->post('/banks/'.$foreign->id.'/transactions', [
            'type' => 'deposit', 'amount' => 10,
        ])->assertNotFound();
        foreach ([['type' => 'withdrawal', 'amount' => 0], ['type' => 'deposit', 'amount' => 0],
            ['type' => 'invalid', 'amount' => 10]] as $data) {
            $this->actingAs($user)->from('/banks')->post('/banks/'.$bank->id.'/transactions', $data)
                ->assertRedirect('/banks')->assertSessionHasErrors();
        }
        $this->actingAs($user)->post('/banks/'.$bank->id.'/transactions', [
            'type' => 'deposit', 'amount' => 10, 'customer_id' => $foreignCustomer->id,
        ])->assertNotFound();
        $bank->update(['is_active' => false]);
        $this->actingAs($user)->post('/banks/'.$bank->id.'/transactions', [
            'type' => 'deposit', 'amount' => 10,
        ])->assertStatus(422);
        $this->actingAs($user)->post('/receipts', [
            'receipt_date' => now()->toDateString(), 'party_type' => 'customer', 'party_id' => $customer->id,
            'cashbox_id' => $bank->id, 'amount' => 10,
        ])->assertNotFound();
        $this->assertSame(1000.0, (float) $bank->fresh()->balance);
        $this->assertSame(1000.0, (float) $foreign->fresh()->balance);
        $this->assertDatabaseCount('cashbox_logs', 0);
        $this->assertDatabaseCount('receipts', 0);
        $user->update(['role' => 'data_entry']);
        $this->actingAs($user)->get('/banks')->assertForbidden();
        $this->actingAs($user)->post('/banks', ['name' => 'Forbidden'])->assertForbidden();
    }

    public function test_bank_withdrawals_can_overdraw_and_continue_from_a_negative_balance(): void
    {
        [$company, $user, $customer, $cash] = $this->records();
        $bank = $this->bank($company);
        $bank->customers()->attach($customer);

        foreach ([
            ['amount' => 1250.25],
            ['amount' => 100.50, 'customer_id' => $customer->id],
        ] as $data) {
            $this->actingAs($user)->post('/banks/'.$bank->id.'/transactions', $data + ['type' => 'withdrawal'])
                ->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertSame(-350.75, (float) $bank->fresh()->balance);
        $this->assertSame(100.0, (float) $cash->fresh()->balance);
        $this->assertDatabaseHas('cashbox_logs', ['cashbox_id' => $bank->id, 'balance_after' => -250.25]);
        $this->assertDatabaseHas('cashbox_logs', ['cashbox_id' => $bank->id, 'balance_after' => -350.75]);
        $this->assertDatabaseHas('payments', ['cashbox_id' => $bank->id, 'customer_id' => $customer->id, 'amount' => 100.50]);
        $this->actingAs($user)->get('/banks?cashbox_id='.$bank->id)->assertOk()
            ->assertViewHas('balance', -350.75)->assertViewHas('totalPayments', 1350.75);
    }

    private function bank(Company $company): Cashbox
    {
        return Cashbox::create(['company_id' => $company->id, 'name' => 'مصرف الرافدين',
            'account_type' => 'bank', 'bank_name' => 'مصرف الرافدين', 'balance' => 1000, 'is_active' => true]);
    }

    private function records(string $suffix = ''): array
    {
        $company = Company::create(['name' => 'شركة البنوك '.$suffix, 'code' => 'BANK'.$suffix, 'status' => 'active',
            'subscription_start' => now()->subDay(), 'subscription_end' => now()->addMonth()]);
        $user = User::factory()->create(['company_id' => $company->id, 'role' => 'admin']);
        $customer = Customer::create(['company_id' => $company->id, 'name' => 'زبون تجريبي']);
        $cash = Cashbox::create(['company_id' => $company->id, 'name' => 'الصندوق الرئيسي',
            'balance' => 100, 'is_active' => true]);
        return [$company, $user, $customer, $cash];
    }
}
