<?php

namespace Tests\Feature;

use App\Helpers\DateHelper;
use App\Models\Account;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\Ledger;
use App\Models\Party;
use App\Models\Payment;
use App\Models\PayrollSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EmployeeSalaryStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_salary_sheet_expense_uses_selected_bs_date_for_payment_and_ledger(): void
    {
        [$user, $employee, $account] = $this->createSalaryContext();
        $salaryDateBs = '2083-01-15';

        $this->postSalarySheet($user, $employee, $account, [
            'salary_date_bs' => $salaryDateBs,
            'leaves' => [$employee->id => '1'],
            'overtimes' => [$employee->id => '2'],
        ])->assertRedirect();

        $payment = Payment::query()->firstOrFail();
        $salary = EmployeeSalary::query()->firstOrFail();
        $salaryDate = DateHelper::toDateInt($salaryDateBs);

        $this->assertSame($salaryDate, (int) $payment->date);
        $this->assertSame($payment->id, (int) $salary->expense_payment_id);
        $this->assertEqualsWithDelta(3150.0, (float) $payment->amount, 0.01);
        $this->assertEqualsWithDelta(3150.0, (float) $salary->net_salary, 0.01);
        $this->assertSame([$salaryDate], Ledger::query()
            ->where('ref_table', 'payments')
            ->where('ref_id', $payment->id)
            ->pluck('date')
            ->unique()
            ->values()
            ->all());
    }

    public function test_posted_salary_sheet_cannot_be_resaved_without_rewriting_payment_and_ledger(): void
    {
        [$user, $employee, $account] = $this->createSalaryContext();

        $this->postSalarySheet($user, $employee, $account)->assertRedirect();

        $salary = EmployeeSalary::query()->firstOrFail();
        $payment = Payment::query()->firstOrFail();

        $this->postSalarySheet($user, $employee, $account, [
            'save_as_expense' => '0',
            'leaves' => [$employee->id => '4'],
            'overtimes' => [$employee->id => '0'],
        ])
            ->assertSessionHasErrors('salary_month_bs');

        $salary->refresh();
        $payment->refresh();

        $this->assertEqualsWithDelta(0.0, (float) $salary->leave_days, 0.01);
        $this->assertEqualsWithDelta(3000.0, (float) $salary->net_salary, 0.01);
        $this->assertEqualsWithDelta(3000.0, (float) $payment->amount, 0.01);
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(2, Ledger::query()->count());
    }

    public function test_salary_linked_payments_cannot_be_deleted_or_mass_edited(): void
    {
        [$admin, $employee, $account] = $this->createSalaryContext(['role' => 0]);

        $this->postSalarySheet($admin, $employee, $account)->assertRedirect();

        $payment = Payment::query()->firstOrFail();

        $this->actingAs($admin)
            ->delete(route('payments.destroy', $payment))
            ->assertRedirect(route('payments.show', $payment))
            ->assertSessionHas('error', 'Salary expense payments cannot be edited or deleted directly.');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'deleted_at' => null,
        ]);

        $this->actingAs($admin)
            ->patchJson(route('payments.mass.rows.update', $payment), [
                'date_bs' => '2083-01-16',
                'party_id' => $employee->party_id,
                'account_id' => $account->id,
                'type' => 'given',
                'amount' => '2500',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment');

        $this->actingAs($admin)
            ->deleteJson(route('payments.mass.rows.destroy', $payment))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment');

        $loadResponse = $this->actingAs($admin)
            ->getJson(route('payments.mass.load', ['date_bs' => '2083-01-15']));

        $loadResponse->assertOk();
        $row = collect($loadResponse->json('rows'))->firstWhere('id', $payment->id);

        $this->assertTrue((bool) $row['is_linked']);
        $this->assertSame('Salary Sheet #'.EmployeeSalary::query()->firstOrFail()->id.' / 2083-01', $row['linked_label']);
    }

    public function test_employee_salary_is_unique_per_tenant_employee_and_month(): void
    {
        [, $employee] = $this->createSalaryContext();

        EmployeeSalary::query()->create($this->salaryAttributes($employee));

        $this->expectException(QueryException::class);

        EmployeeSalary::query()->create($this->salaryAttributes($employee));
    }

    private function createSalaryContext(array $userAttributes = []): array
    {
        /** @var User $user */
        $user = User::factory()->create($userAttributes);

        $party = Party::query()->create([
            'name' => 'Salary Employee',
            'phone' => null,
        ]);

        $employee = Employee::query()->create([
            'party_id' => $party->id,
            'salary' => 3000,
        ]);

        $account = Account::query()->create([
            'name' => 'Salary Cash',
            'type' => 'cash',
        ]);

        PayrollSetting::query()->create([
            'leave_fine_per_day' => 50,
            'overtime_money_per_day' => 100,
            'payment_sidebar_limit' => 10,
        ]);

        return [$user, $employee, $account];
    }

    private function postSalarySheet(User $user, Employee $employee, Account $account, array $overrides = []): TestResponse
    {
        $payload = array_replace_recursive([
            'salary_month_bs' => '2083-01',
            'salary_date_bs' => '2083-01-15',
            'account_id' => $account->id,
            'leaves' => [$employee->id => '0'],
            'overtimes' => [$employee->id => '0'],
            'save_as_expense' => '1',
            'remarks' => null,
        ], $overrides);

        return $this->actingAs($user)->post(route('employee-salaries.store'), $payload);
    }

    private function salaryAttributes(Employee $employee): array
    {
        $employee->loadMissing('party');

        return [
            'employee_id' => $employee->id,
            'employee_name' => $employee->party?->name ?? 'Salary Employee',
            'employee_code' => $employee->party?->phone,
            'party_id' => $employee->party_id,
            'salary_date' => DateHelper::bsToAd('2083-01-01'),
            'salary_month' => '2083-01',
            'basic_salary' => 3000,
            'allowance' => 0,
            'deduction' => 0,
            'leave_days' => 0,
            'overtime_days' => 0,
            'net_salary' => 3000,
        ];
    }
}
