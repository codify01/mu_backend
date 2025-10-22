<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Models\Plan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class BinaryPairingBonus extends Command
{
    protected $signature = 'bonus:binary-pairing';
    protected $description = 'Pay binary-pairing bonuses safely with caps and idempotency';

    public function handle()
    {
        $this->info('🚀 Starting daily binary pairing bonus payout...');

        /**
         * Plan config (using plan names):
         * - percent: % of 30 PV per pair
         * - per_pair: informational (₦), not used directly since we compute using EXCHANGE_RATE
         * - daily_cap / monthly_cap: caps in ₦
         */
        $planConfig = [
            'lunch' => ['percent' => 0.05,  'pv_per_pair' => 30, 'daily_cap_pairs' => 10,  'daily_cap_amount' => 9000,    'monthly_cap_amount' => 270000],    // Lunch
            'ignite' => ['percent' => 0.05,  'pv_per_pair' => 30, 'daily_cap_pairs' => 10,  'daily_cap_amount' => 9000,    'monthly_cap_amount' => 270000],    // Ignite
            'momentum' => ['percent' => 0.10,  'pv_per_pair' => 30, 'daily_cap_pairs' => 20,  'daily_cap_amount' => 36000,   'monthly_cap_amount' => 1080000],   // Momentum
            'power' => ['percent' => 0.12,  'pv_per_pair' => 30, 'daily_cap_pairs' => 40,  'daily_cap_amount' => 86400,   'monthly_cap_amount' => 2592000],   // Power
            'scale' => ['percent' => 0.14,  'pv_per_pair' => 30, 'daily_cap_pairs' => 60,  'daily_cap_amount' => 151200,  'monthly_cap_amount' => 4536000],   // Scale
            'turbo' => ['percent' => 0.16,  'pv_per_pair' => 30, 'daily_cap_pairs' => 80,  'daily_cap_amount' => 230400,  'monthly_cap_amount' => 6912000],   // Turbo
            'legend' => ['percent' => 0.20,  'pv_per_pair' => 30, 'daily_cap_pairs' => 100, 'daily_cap_amount' => 360000,  'monthly_cap_amount' => 10800000],  // Legend
        ];



        $summary = [];
        $today   = Carbon::today();
        $monthStart = $today->copy()->startOfMonth();
        $monthEnd   = $today->copy()->endOfMonth();

        $rate = (int) env('EXCHANGE_RATE', 600);
        if ($rate <= 0) {
            $this->error('Invalid EXCHANGE_RATE. Aborting.');
            return Command::FAILURE;
        }

        // Iterate in chunks to avoid memory blow-ups
        User::where('enabled', true)
            ->with('plan') // Eager load the plan relationship
            ->orderBy('id')
            ->chunkById(200, function ($users) use (
                &$summary,
                $planConfig,
                $today,
                $monthStart,
                $monthEnd,
                $rate,
            ) {
                foreach ($users as $user) {
                    try {
                        $userPlan = Plan::find($user->plan);
                        if (!$userPlan || !isset($planConfig[strtolower($userPlan->name)])) {
                            continue;
                        }
                        $config = $planConfig[strtolower($userPlan->name)];
                        $planName = $userPlan->name;

                        // Compute PV on both legs
                        $leftPV   = $this->sumLegPV($user, 'left');
                        $rightPV  = $this->sumLegPV($user, 'right');
                        $weakerPV = min($leftPV, $rightPV);

                        $lastPaidPV = (int) ($user->last_paid_binary_pv ?? 0);
                        if ($weakerPV <= $lastPaidPV) {
                            continue;
                        }

                        $newPV    = $weakerPV - $lastPaidPV;
                        $pvPerPair = $config['pv_per_pair'];
                        $percent = $config['percent'];
                        $dailyCapPairs = $config['daily_cap_pairs'];
                        $nairaPerPair = (int) round(($percent * $pvPerPair) * $rate);
                        $newPairs = intdiv($newPV, $pvPerPair);

                        if ($newPairs <= 0) {
                            continue;
                        }

                        // Simple approach: Count pairs from today's transactions
                        // Get all binary transactions for today
                        $todayTransactions = $user->transactions()
                            ->where('transaction_type', 'binary_pairing_bonus')
                            ->whereDate('created_at', $today)
                            ->get();

                        $paidTodayAmount = $todayTransactions->sum('amount');

                        // Calculate pairs paid today by dividing total amount by naira per pair
                        $paidTodayPairs = $nairaPerPair > 0 ? intdiv($paidTodayAmount, $nairaPerPair) : 0;

                        // Cap pairs per day based on remaining daily pairs
                        $remainingDailyPairs = max(0, $dailyCapPairs - $paidTodayPairs);
                        $effectivePairs = min($newPairs, $remainingDailyPairs);

                        if ($effectivePairs <= 0) {
                            $this->info("Daily pair cap reached for {$user->username} (Plan: {$planName}) - Paid today: {$paidTodayPairs}, Cap: {$dailyCapPairs}");
                            continue;
                        }

                        // Use effective pairs instead of newPairs
                        $newPairs = $effectivePairs;

                        $binaryBonus = (int) ($newPairs * $nairaPerPair);

                        // Cap by daily amount (additional safety check)
                        $remainingDailyAmount = max(0, (int) $config['daily_cap_amount'] - $paidTodayAmount);
                        $binaryPayout = min($binaryBonus, $remainingDailyAmount);

                        // Cap by monthly amount
                        $paidThisMonthBinary = (int) $user->transactions()
                            ->where('transaction_type', 'binary_pairing_bonus')
                            ->whereBetween('created_at', [$monthStart, $monthEnd])
                            ->sum('amount');
                        $remainingMonthly = max(0, (int) $config['monthly_cap_amount'] - $paidThisMonthBinary);
                        $binaryPayout = min($binaryPayout, $remainingMonthly);

                        // Debug logging with PV progression
                        $nextPV = $lastPaidPV + ($newPairs * $pvPerPair);
                        $this->info("💰 {$user->username} | Plan: {$planName} | Weaker PV: {$weakerPV} | Last Paid: {$lastPaidPV} | New PV: {$newPV} | Progress: {$lastPaidPV} → {$nextPV} | Pairs: {$newPairs} | Daily: {$paidTodayPairs}/{$dailyCapPairs} | Amount: ₦{$binaryPayout}");

                        if ($binaryPayout > 0) {
                            try {
                                DB::transaction(function () use ($user, $binaryPayout, $lastPaidPV, $newPairs, $pvPerPair) {
                                    // lock row to avoid race conditions on concurrent runs
                                    $locked = User::where('id', $user->id)->lockForUpdate()->first();

                                    $locked->earning_wallet = (int) $locked->earning_wallet + (int) $binaryPayout;
                                    $locked->last_paid_binary_pv = (int) $lastPaidPV + ($newPairs * $pvPerPair);
                                    $locked->save();

                                    $locked->transactions()->create([
                                        'amount'           => (int) $binaryPayout,
                                        'transaction_type' => 'binary_pairing_bonus',
                                        'ref_no'           => uniqid('binpair_'),
                                        'status'           => 'success',
                                    ]);
                                });

                                $summary[] = [
                                    'user_id'      => $user->id,
                                    'username'     => $user->username,
                                    'plan'         => $planName,
                                    'pairs'        => $newPairs,
                                    'binary_bonus' => $binaryPayout,
                                    'left_pv'      => $leftPV,
                                    'right_pv'     => $rightPV,
                                ];

                                $this->info("✅ Paid ₦{$binaryPayout} binary bonus to {$user->username} (Plan: {$planName}) | Pairs: {$newPairs} | Left PV: {$leftPV} | Right PV: {$rightPV}");
                            } catch (\Exception $e) {
                                $this->error("❌ Failed to pay binary bonus to {$user->username}: " . $e->getMessage());
                            }
                        } else {
                            $this->info("❌ No payout for {$user->username} (Plan: {$planName}) - Amount after caps: ₦{$binaryPayout}");
                        }
                    } catch (\Exception $e) {
                        $this->error("❌ Error processing user {$user->username}: " . $e->getMessage());
                    }
                }
            });

        // Summary statistics
        $totalPaid = array_sum(array_column($summary, 'binary_bonus'));
        $totalUsers = count($summary);
        $totalPairs = array_sum(array_column($summary, 'pairs'));

        $this->info("📊 SUMMARY:");
        $this->info("💰 Total Amount Paid: ₦" . number_format($totalPaid));
        $this->info("👥 Users Paid: {$totalUsers}");
        $this->info("🔗 Total Pairs Processed: {$totalPairs}");

        $finalMsg = "✅ Daily binary pairing bonus payout completed at " . Carbon::now();
        $this->info($finalMsg);

        return Command::SUCCESS;
    }

    /**
     * Recursively sum total_pv for all users on a given leg.
     * NOTE: relies on a placementDownlines() relation that returns children with columns: user_id, leg.
     */
    protected function sumLegPV(User $user, string $leg, array &$visited = []): int
    {
        if (!in_array($leg, ['left', 'right'], true)) {
            return 0;
        }

        $pv = 0;

        try {
            // Only filter by leg at the *root* level
            $firstDownlines = $user->placementDownlines()
                ->where('leg', $leg)
                ->with(['user'])
                ->get();

            foreach ($firstDownlines as $placement) {
                $downlineUser = $placement->user;
                if (!$downlineUser) {
                    continue;
                }

                $descendantPV = $this->sumAllDescendantsPV($downlineUser, $visited);
                $pv += $descendantPV;
            }
        } catch (\Exception $e) {
            // Error calculating leg PV - return 0
        }

        return $pv;
    }

    /**
     * Recursively sum PV for a user and *all their descendants* (both left and right).
     */
    protected function sumAllDescendantsPV(User $user, array &$visited = []): int
    {
        if (in_array($user->id, $visited, true)) {
            return 0; // prevent infinite loop or double count
        }

        $visited[] = $user->id;

        try {
            $userPV = (int) ($user->personal_pv ?? 0);
            $totalPV = $userPV;

            // Traverse ALL children (no leg restriction here)
            $downlines = $user->placementDownlines()->with(['user'])->get();

            foreach ($downlines as $placement) {
                $downlineUser = $placement->user;
                if (!$downlineUser) {
                    continue;
                }

                $descendantPV = $this->sumAllDescendantsPV($downlineUser, $visited);
                $totalPV += $descendantPV;
            }

            return $totalPV;
        } catch (\Exception $e) {
            return 0;
        }
    }
}
