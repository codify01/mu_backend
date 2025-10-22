<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;
use App\Models\Transaction;
use App\Models\Withdraw;
use Carbon\Carbon;
class WeeklyWithdrawal extends Command
{
    protected $signature = 'withdraw:weekly';
    protected $description = 'Auto withdraw all earning_wallet balances above 1600 every Thursday';

    public function handle()
    {
        $this->info("🚀 Starting weekly earning_wallet withdrawal process...");

        DB::beginTransaction();
        try {
            $users = User::where('earning_wallet', '>=', 1600)->get();

            foreach ($users as $user) {
                $amount = $user->earning_wallet;
                  if (empty($user->bank_name) || empty($user->account_name) || empty($user->account_number)) {
        $this->warn("⚠️ Skipping user #{$user->id} - missing bank details.");
        continue;
    }
                if ($amount < 1600) {
                    continue; 
                }

                $maintenanceFee = $amount * 0.05;
                $finalAmount = $amount - $maintenanceFee;

                $refNo = 'wid-' . uniqid();

                $transaction = Transaction::create([
                    'user_id'          => $user->id,
                    'transaction_type' => 'withdraw_earning',
                    'amount'           => $finalAmount,
                    'ref_no'           => $refNo,
                    'status'           => 'success',
                ]);
                 Transaction::create([
                    'user_id'          => $user->id,
                    'transaction_type' => 'maintenance_fee',
                    'amount'           => $maintenanceFee,
                    'ref_no'           => 'mnt-' . uniqid(),
                    'status'           => 'success',
                ]);
                Withdraw::create([
                    'transaction_id' => $transaction->id,
                    'user_id'        => $user->id,
                    'bank_name'      => $user->bank_name,
                    'account_name'   => $user->account_name,
                    'account_number' => $user->account_number,
                    'status'         => 'success',
                ]);

                $user->earning_wallet = 0;
                $user->save();

                $this->info("✅ Withdrawal processed for user #{$user->id}, Amount: {$amount}");
            }

            DB::commit();
            $this->info("🎉 Weekly earning wallet withdrawal completed successfully!");
        } catch (\Exception $e) {
            DB::rollBack();
            $this->error("❌ Error: " . $e->getMessage());
        }
    }
}
