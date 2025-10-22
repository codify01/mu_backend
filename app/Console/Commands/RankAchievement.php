<?php

namespace App\Console\Commands;

use App\Models\Referral;
use Illuminate\Console\Command;
use App\Models\User;
use App\Models\Transaction;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RankAchievement extends Command
{
    protected $signature = 'bonus:rank-achievement';
    protected $description = 'Calculate and process rank achievements for users';

    protected $awarded = [];

    public function handle()
    {
        $this->info('🚀 Starting daily rank achievements calculation...');

        $rankConfig = [
            1  => ['title' => 'Marble',     'bonus_amount' => 150000,    'pv_needed' => 3000,   'extra' => 'cash'],
            2  => ['title' => 'Quartz1',    'bonus_amount' => 250000,    'pv_needed' => 6000,   'extra' => 'Tablet'],
            3  => ['title' => 'Quartz2',    'bonus_amount' => 500000,    'pv_needed' => 12000,  'extra' => 'Laptop'],
            4  => ['title' => 'Amethyst1',  'bonus_amount' => 1000000,   'pv_needed' => 25000,  'extra' => 'cash'],
            5  => ['title' => 'Amethyst2',  'bonus_amount' => 2000000,   'pv_needed' => 50000,  'extra' => 'cash'],
            6  => ['title' => 'Topaz',      'bonus_amount' => 4000000,   'pv_needed' => 105000, 'extra' => 'Trip'],
            7  => ['title' => 'Sapphire',   'bonus_amount' => 7000000,   'pv_needed' => 215000, 'extra' => 'Car'],
            8  => ['title' => 'Ruby',       'bonus_amount' => 13000000,  'pv_needed' => 435000, 'extra' => 'SUV'],
            9  => ['title' => 'Diamond',    'bonus_amount' => 25000000,  'pv_needed' => 890000, 'extra' => 'Land'],
            10 => ['title' => 'Jewel',      'bonus_amount' => 50000000,  'pv_needed' => 1850000, 'extra' => 'House'],
            11 => ['title' => 'Crown Jewel', 'bonus_amount' => 100000000, 'pv_needed' => 3800000, 'extra' => 'Mansion'],
        ];

        // ✅ Sort by rank level ascending (lowest to highest)
        $sortedRanks = collect($rankConfig)->sortBy(function ($rank, $level) {
            return $level;
        });

        User::where('enabled', true)
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($sortedRanks, $rankConfig) {
                foreach ($users as $user) {
                    $this->processUserRankAchievements($user, $sortedRanks, $rankConfig);
                }
            });

        $finalMsg = "✅ Daily rank achievements calculation completed at " . Carbon::now();
        $this->info($finalMsg);

        // Display summary
        if (count($this->awarded) > 0) {
            $this->info("\n📊 Summary of Rank Achievements:");
            $this->table(
                ['Username', 'Rank', 'Bonus', 'Left PV', 'Right PV'],
                collect($this->awarded)->map(fn($a) => [
                    $a['username'],
                    $a['rank'],
                    '₦' . $a['bonus'],
                    $a['leftPV'],
                    $a['rightPV']
                ])
            );
        }

        return Command::SUCCESS;
    }

    protected function processUserRankAchievements($user, $sortedRanks, $rankConfig)
    {
        $planId = (int) $user->plan;

        // ✅ Skip users with insufficient plan
        if ($planId < 3) {
            return;
        }

        // ✅ Get direct sponsor
        $directReferral = Referral::where('user_id', $user->id)->first();
        if (!$directReferral) {
            return; // No sponsor found
        }

        // ✅ Skip if sponsor does not have sufficient plan
        $sponsor = User::where('id', $directReferral->sponsor_id)->first();
        if (!$sponsor || (int) $sponsor->plan < 3) {
            return;
        }

        $leftPV = $this->sumLegPV($user, 'left');
        $rightPV = $this->sumLegPV($user, 'right');

        // ✅ Get current rank level (0 if no rank set)
        $currentRankLevel = $this->getCurrentRankLevel($user, $rankConfig);

        $this->info("👤 Processing {$user->username} - Current Rank Level: {$currentRankLevel}, Left PV: {$leftPV}, Right PV: {$rightPV}");

        // ✅ Process ranks in ascending order starting from current rank + 1
        foreach ($sortedRanks as $rankLevel => $rank) {
            // Skip ranks they already have
            if ($rankLevel <= $currentRankLevel) {
                continue;
            }

            // Check PV requirements for both legs
            if ($leftPV < $rank['pv_needed'] || $rightPV < $rank['pv_needed']) {
                break; // Stop here - they don't qualify for this rank or higher ones
            }

            // ✅ Check if already paid for THIS specific rank 
            $alreadyPaidThisRank = $user->transactions()
                ->where('transaction_type', 'rank_achievement')
                ->exists();

            if ($alreadyPaidThisRank) {
                $this->info("⏭️  {$user->username} already received {$rank['title']} bonus - skipping");
                $currentRankLevel = $rankLevel; // Update current level
                continue; // Skip to next rank
            }

            // ✅ Award this rank
            $this->awardRankBonus($user, $rankLevel, $rank);
            $currentRankLevel = $rankLevel; // Update for next iteration
        }
    }

    protected function getCurrentRankLevel($user, $rankConfig)
    {
        // If user has a rank set, find its level
        if (!empty($user->rank)) {
            foreach ($rankConfig as $level => $config) {
                if ($config['title'] === $user->rank) {
                    return $level;
                }
            }
        }

        return 0; // No rank or rank not found
    }

    protected function awardRankBonus($user, $rankLevel, $rank)
    {
        try {
            DB::transaction(function () use ($user, $rankLevel, $rank) {
                // ✅ Lock user for update to prevent concurrent modifications
                $lockedUser = User::where('id', $user->id)->lockForUpdate()->first();

                if (!$lockedUser) {
                    throw new \Exception("User not found for locking");
                }

                // ✅ Update user's rank in database
                $lockedUser->rank = $rank['title']; // Ensure this value matches allowed rank values in your users table

                // ✅ Add bonus to incentive_wallet
                $lockedUser->incentive_wallet = (int)$lockedUser->incentive_wallet + (int)$rank['bonus_amount'];
                $lockedUser->save();

                // ✅ Create transaction record for rank achievement
                Transaction::create([
                    'user_id' => $lockedUser->id,
                    'transaction_type' => 'rank_achievement',
                    'amount' => $rank['bonus_amount'],
                    'ref_no' => 'RA-' . uniqid(),
                    'status' => 'success'
                ]);
            });

            // ✅ Console output and logging after successful transaction
            $this->info("🏅 Paid ₦" . number_format($rank['bonus_amount']) . " to {$user->username} for {$rank['title']}");

            // Store for summary
            $this->awarded[] = [
                'username' => $user->username,
                'rank'     => $rank['title'],
                'bonus'    => number_format($rank['bonus_amount']),
                'leftPV'   => $this->sumLegPV($user, 'left'),
                'rightPV'  => $this->sumLegPV($user, 'right'),
            ];

            // ✅ Pay leadership bonuses AFTER main bonus transaction completes
            $this->payLeadershipBonuses($user, $rank);
        } catch (\Exception $e) {
            $this->error("❌ Failed to award rank bonus to {$user->username}: " . $e->getMessage());
            Log::error("Rank achievement failed", [
                'user_id' => $user->id,
                'username' => $user->username,
                'rank' => $rank['title'],
                'error' => $e->getMessage()
            ]);
        }
    }

    protected function calculateSubtreePV(User $user, array &$visited, int $depth = 0): int
    {
        if (in_array($user->id, $visited)) {
            return 0;
        }

        $visited[] = $user->id;
        $indent = str_repeat('  ', $depth);
        $totalPV = (int) ($user->personal_pv ?? 0);

        $this->info("{$indent}├─ {$user->username}: {$user->personal_pv} PV");

        // ✅ Get ALL direct downlines (both legs) using Referral model directly
        $allDownlines = Referral::where('placement_id', $user->id)
            ->with(['user'])
            ->get();

        foreach ($allDownlines as $placement) {
            if ($placement->user && !in_array($placement->user->id, $visited)) {
                $subtreePV = $this->calculateSubtreePV($placement->user, $visited, $depth + 1);
                $totalPV += $subtreePV;
            }
        }

        return $totalPV;
    }

    protected function sumLegPV(User $user, string $leg, array $visited = [], int $depth = 0): int
    {
        if (!in_array($leg, ['left', 'right'], true)) {
            return 0;
        }

        // ✅ Prevent infinite recursion
        if (in_array($user->id, $visited)) {
            return 0;
        }

        $visited[] = $user->id;
        $indent = str_repeat('  ', $depth);

        // ✅ Get the root of this leg using Referral model directly
        $legRoot = Referral::where('placement_id', $user->id)
            ->where('leg', $leg)
            ->with(['user'])
            ->first();

        if (!$legRoot || !$legRoot->user) {
            $this->info("{$indent}└─ No {$leg} leg for {$user->username}");
            return 0;
        }

        $this->info("{$indent}└─ {$leg} leg root: {$legRoot->user->username} (PV: {$legRoot->user->personal_pv})");

        // ✅ Calculate total PV from this leg root and all descendants
        return $this->calculateSubtreePV($legRoot->user, $visited, $depth + 1);
    }

    protected function payLeadershipBonuses(User $achiever, array $rank): void
    {
        $this->info("💼 Processing leadership bonuses for {$achiever->username}'s {$rank['title']} achievement...");

        // ✅ Get upline sponsors - walk up the referral chain
        $uplines = $this->getUplineSponsors($achiever, 2); // Get 2 generations

        if (empty($uplines)) {
            $this->info("   ℹ️  No qualified upline sponsors found");
            return;
        }

        foreach ($uplines as $generation => $sponsorId) {
            // Get the sponsor user
            $sponsor = User::where('id', $sponsorId)->first();

            $this->info("   [DEBUG] Gen {$generation} sponsor ID: {$sponsorId} " . ($sponsor ? "Username: {$sponsor->username}, Rank: {$sponsor->rank}, Enabled: {$sponsor->enabled}" : "Sponsor not found"));

            if (!$sponsor) {
                $this->info("   ⚠️  Gen {$generation} sponsor (ID: {$sponsorId}) not found");
                continue;
            }
            if (!$sponsor->enabled) {
                $this->info("   ⚠️  Gen {$generation} sponsor {$sponsor->username} is not enabled");
                continue;
            }

            // Check if sponsor has a leadership rank to qualify for bonus
            if (!$this->hasLeadershipRank($sponsor)) {
                $this->info("   ⚠️  Gen {$generation} sponsor {$sponsor->username} ({$sponsor->rank}) - Not a leadership rank");
                continue;
            }

            // Get leadership bonus rate based on generation
            $bonusRate = $this->getLeadershipBonusRate($generation);
            $this->info("   [DEBUG] Gen {$generation} bonus rate: " . ($bonusRate * 100) . "%");

            if ($bonusRate > 0) {
                // Calculate bonus amount (10% gen 1, 5% gen 2 of the rank achievement bonus)
                $leadershipBonus = round($rank['bonus_amount'] * $bonusRate);
                $this->info("   [DEBUG] Gen {$generation} calculated bonus: ₦" . number_format($leadershipBonus));

                if ($leadershipBonus > 0) {
                    try {
                        DB::transaction(function () use ($sponsor, $leadershipBonus, $generation, $achiever, $rank) {
                            // Lock sponsor for update
                            $lockedSponsor = User::where('id', $sponsor->id)->lockForUpdate()->first();

                            if ($lockedSponsor) {
                                // ✅ FIXED: Use incentive_wallet to match rank achievement bonus wallet
                                $lockedSponsor->incentive_wallet = (int)$lockedSponsor->incentive_wallet + (int)$leadershipBonus;
                                $lockedSponsor->save();

                                // ✅ Create transaction
                                Transaction::create([
                                    'user_id' => $lockedSponsor->id,
                                    'transaction_type' => 'leadership_bonus',
                                    'amount' => $leadershipBonus,
                                    'ref_no' => 'LB-' . uniqid(),
                                    'status' => 'success'
                                ]);
                            }
                        });

                        // Console output
                        $this->info("   👑 Paid ₦" . number_format($leadershipBonus) . " to {$sponsor->username} ({$sponsor->rank}) - Gen {$generation} (" . ($bonusRate * 100) . "%)");
                    } catch (\Exception $e) {
                        $this->error("   ❌ Failed to pay leadership bonus to {$sponsor->username}: " . $e->getMessage());
                    }
                }
            }
        }
    }

    /**
     * ✅ Get upline sponsors by walking up the referral chain
     */
    private function getUplineSponsors(User $user, int $maxGenerations = 2): array
    {
        $uplines = [];
        $currentUserId = $user->id;

        for ($gen = 1; $gen <= $maxGenerations; $gen++) {
            // Get the direct sponsor of current user
            $referral = Referral::where('user_id', $currentUserId)->first();

            if (!$referral || !$referral->sponsor_id) {
                break; // No more uplines
            }

            $uplines[$gen] = $referral->sponsor_id;
            $currentUserId = $referral->sponsor_id; // Move up the chain
        }

        return $uplines;
    }

    /**
     * ✅ Check if user has a leadership rank to qualify for leadership bonus
     */
    private function hasLeadershipRank(User $user): bool
    {
        // Leadership ranks (Bronze and above qualify for leadership bonus)
        $leadershipRanks = [
            'Bronze',
            'Silver',
            'Gold',
            'Platinum',
            'Diamond',
            'Blue Diamond',
            'Black Diamond',
            'Royal Diamond',
            'Crown Ambassador',
            'Double Crown Ambassador'
        ];

        return !empty($user->rank) && in_array($user->rank, $leadershipRanks);
    }

    /**
     * ✅ Get leadership bonus rate based on generation only
     */
    private function getLeadershipBonusRate(int $generation): float
    {
        // Fixed rates based on generation (same for all qualified sponsors)
        $rates = [
            1 => 0.10, // 10% on First Generation
            2 => 0.05, // 5% on Second Generation
        ];

        return $rates[$generation] ?? 0;
    }
}