<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\User;

class ReferralService
{
     /**
      * Create a referral record for a new user
      *
      * @param int $userId - The new user's ID
      * @param int $sponsorId - The sponsor's ID (who referred)
      * @param int $placementId - The placement parent's ID
      * @param string $leg - 'left' or 'right'
      * @return Referral
      */
     public function createReferral($userId, $sponsorId, $placementId, $leg = null)
     {
          // Calculate level based on placement parent's level
          $placementParentReferral = Referral::where('user_id', $placementId)->first();
          $level = $placementParentReferral ? $placementParentReferral->level + 1 : 1;

          // If no leg specified, find the first available leg
          if (!$leg) {
               $leg = $this->findAvailableLeg($placementId);
          }

          return Referral::create([
               'user_id' => $userId,
               'sponsor_id' => $sponsorId,
               'placement_id' => $placementId,
               'leg' => $leg,
               'level' => $level
          ]);
     }

     /**
      * Find the first available leg for a placement
      *
      * @param int $placementId
      * @return string|null
      */
     public function findAvailableLeg($placementId)
     {
          $existingLegs = Referral::where('placement_id', $placementId)
               ->whereNotNull('leg')
               ->pluck('leg')
               ->toArray();

          if (!in_array('left', $existingLegs)) {
               return 'left';
          } elseif (!in_array('right', $existingLegs)) {
               return 'right';
          }

          return null; // Both legs are occupied
     }

     /**
      * Find the best placement for auto-placement
      * Searches for the first available position in the sponsor's downline
      *
      * @param int $sponsorId
      * @return array ['placement_id' => int, 'leg' => string] or null
      */
     public function findBestPlacement($sponsorId)
     {
          // First check if sponsor has available legs
          $sponsorAvailableLeg = $this->findAvailableLeg($sponsorId);
          if ($sponsorAvailableLeg) {
               return [
                    'placement_id' => $sponsorId,
                    'leg' => $sponsorAvailableLeg
               ];
          }

          // If sponsor is full, search their downline breadth-first
          return $this->searchDownlineForPlacement($sponsorId);
     }

     /**
      * Search downline breadth-first for available placement
      *
      * @param int $rootId
      * @param int $maxDepth
      * @return array|null
      */
     private function searchDownlineForPlacement($rootId, $maxDepth = 10)
     {
          $queue = [$rootId];
          $visited = [];
          $currentDepth = 0;

          while (!empty($queue) && $currentDepth < $maxDepth) {
               $currentLevelSize = count($queue);

               for ($i = 0; $i < $currentLevelSize; $i++) {
                    $currentUserId = array_shift($queue);

                    if (in_array($currentUserId, $visited)) {
                         continue;
                    }

                    $visited[] = $currentUserId;

                    // Check if this user has available legs
                    $availableLeg = $this->findAvailableLeg($currentUserId);
                    if ($availableLeg) {
                         return [
                              'placement_id' => $currentUserId,
                              'leg' => $availableLeg
                         ];
                    }

                    // Add their children to queue
                    $children = Referral::where('placement_id', $currentUserId)
                         ->pluck('user_id')
                         ->toArray();

                    $queue = array_merge($queue, $children);
               }

               $currentDepth++;
          }

          return null; // No available placement found
     }

     /**
      * Get user's total network count
      *
      * @param int $userId
      * @return int
      */
     public function getTotalNetworkCount($userId)
     {
          return $this->countDownlines($userId);
     }

     /**
      * Count all downlines recursively
      *
      * @param int $userId
      * @param array $visited
      * @return int
      */
     private function countDownlines($userId, $visited = [])
     {
          if (in_array($userId, $visited)) {
               return 0;
          }

          $visited[] = $userId;
          $count = 0;

          // Count direct referrals
          $directReferrals = Referral::where('sponsor_id', $userId)->pluck('user_id')->toArray();
          $count += count($directReferrals);

          // Count their downlines recursively
          foreach ($directReferrals as $referralId) {
               $count += $this->countDownlines($referralId, $visited);
          }

          return $count;
     }

    /**
     * Get referral ID for a user.
     *
     * @param int $userId
     * @return int|null
     */
    public function getReferralId($userId)
    {
        $referral = \App\Models\Referral::where('user_id', $userId)->first();
        return $referral ? $referral->id : null;
    }
     /**
      * Get leg statistics for a user
      *
      * @param int $userId
      * @return array
      */
     public function getLegStatistics($userId)
     {
          $leftLeg = Referral::where('placement_id', $userId)->where('leg', 'left')->first();
          $rightLeg = Referral::where('placement_id', $userId)->where('leg', 'right')->first();

          $leftCount = $leftLeg ? $this->getTotalNetworkCount($leftLeg->user_id) + 1 : 0;
          $rightCount = $rightLeg ? $this->getTotalNetworkCount($rightLeg->user_id) + 1 : 0;

          return [
               'left_leg' => [
                    'user' => $leftLeg ? $leftLeg->user : null,
                    'count' => $leftCount
               ],
               'right_leg' => [
                    'user' => $rightLeg ? $rightLeg->user : null,
                    'count' => $rightCount
               ],
               'total_count' => $leftCount + $rightCount
          ];
     }
}
