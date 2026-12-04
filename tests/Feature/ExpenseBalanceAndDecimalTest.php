<?php

namespace Tests\Feature;

use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpenseBalanceAndDecimalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function createActiveCashAdvance(User $karyawan, float $amount = 100000.00): CashAdvance
    {
        return CashAdvance::create([
            'ca_number' => 'CA-TEST-'.uniqid(),
            'user_id' => $karyawan->id,
            'project_name' => 'Proyek Uji Saldo Desimal',
            'purpose' => 'Pengujian input struk dan saldo desimal',
            'requested_amount' => $amount,
            'approved_amount' => $amount,
            'status' => 'ACTIVE',
            'disbursed_at' => now()->subDays(2),
            'due_date' => now()->addDays(14),
        ]);
    }

    public function test_karyawan_input_decimal_expense_deducts_balance_accurately(): void
    {
        Storage::fake('public');

        $karyawan = User::where('email', 'karyawan@technodrives.co.id')->firstOrFail();
        $ca = $this->createActiveCashAdvance($karyawan, 100000.00);

        $this->actingAs($karyawan);

        $response = $this->post(route('expenses.store', $ca), [
            'transaction_date' => now()->format('Y-m-d'),
            'description' => 'Pembelian kabel dan konektor desimal',
            'category' => 'material',
            'amount' => '12500.75',
            'vendor_name' => 'Toko Listrik Jaya',
            'receipts' => [
                UploadedFile::fake()->create('struk.pdf', 100, 'application/pdf'),
            ],
        ]);

        $response->assertRedirect(route('cash-advances.show', $ca));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('expenses', [
            'cash_advance_id' => $ca->id,
            'description' => 'Pembelian kabel dan konektor desimal',
            'amount' => '12500.75',
        ]);

        $ca->refresh();
        $this->assertEqualsWithDelta(87499.25, $ca->current_balance, 0.001);
    }

    public function test_karyawan_cannot_input_expense_exceeding_balance_unless_talangan(): void
    {
        Storage::fake('public');

        $karyawan = User::where('email', 'karyawan@technodrives.co.id')->firstOrFail();
        $ca = $this->createActiveCashAdvance($karyawan, 50000.00);

        $this->actingAs($karyawan);

        $response = $this->post(route('expenses.store', $ca), [
            'transaction_date' => now()->format('Y-m-d'),
            'description' => 'Pengeluaran melebihi saldo',
            'category' => 'material',
            'amount' => '50000.50',
            'vendor_name' => 'Toko Besar',
            'receipts' => [
                UploadedFile::fake()->create('struk.pdf', 100, 'application/pdf'),
            ],
        ]);

        $response->assertSessionHasErrors('amount');

        $ca->refresh();
        $this->assertEqualsWithDelta(50000.00, $ca->current_balance, 0.001);
    }

    public function test_karyawan_can_update_expense_with_decimal_amount(): void
    {
        $karyawan = User::where('email', 'karyawan@technodrives.co.id')->firstOrFail();
        $ca = $this->createActiveCashAdvance($karyawan, 100000.00);

        $expense = Expense::create([
            'cash_advance_id' => $ca->id,
            'user_id' => $karyawan->id,
            'transaction_date' => now()->format('Y-m-d'),
            'description' => 'Beli baut',
            'category' => 'material',
            'amount' => 10000.00,
            'vendor_name' => 'Toko Baut',
            'verification_status' => 'PENDING',
        ]);

        $this->actingAs($karyawan);

        $response = $this->put(route('expenses.update', $expense), [
            'transaction_date' => $expense->transaction_date->format('Y-m-d'),
            'description' => $expense->description,
            'category' => $expense->category,
            'amount' => '5432.25',
            'vendor_name' => $expense->vendor_name,
        ]);

        $response->assertRedirect(route('cash-advances.show', $ca));
        $response->assertSessionHas('success');

        $expense->refresh();
        $this->assertEqualsWithDelta(5432.25, (float) $expense->amount, 0.001);

        $ca->refresh();
        $this->assertEqualsWithDelta(94567.75, $ca->current_balance, 0.001);
    }

    public function test_expense_create_page_renders_with_realtime_balance_and_decimal_support(): void
    {
        $karyawan = User::where('email', 'karyawan@technodrives.co.id')->firstOrFail();
        $ca = $this->createActiveCashAdvance($karyawan, 125000.50);

        $this->actingAs($karyawan);

        $response = $this->get(route('expenses.create', $ca));

        $response->assertStatus(200);
        $response->assertSee('remainingBalance');
        $response->assertSee('updateAmount($event)');
        $response->assertSee('125.000,50');
    }
}
