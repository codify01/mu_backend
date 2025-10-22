<?php

namespace App\Http\Controllers;

use App\Models\Referral;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Plan;
use App\Services\ReferralService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ReferralController extends Controller
{
    protected $referralService;

    public function __construct(ReferralService $referralService)
    {
        $this->referralService = $referralService;
    }

    /**
     * Build binary tree structure for a user
     */
    protected function buildBinaryTree($userId)
    {
        // Input validation
        if (!$userId || !is_numeric($userId)) {
            return null;
        }
        $user = User::find($userId);
        if (!$user) {
            return null;
        }

        // Get direct left and right referrals (only immediate children)
        $leftReferral = Referral::where('placement_id', $userId)
            ->where('leg', 'left')
            ->with('user')
            ->first();

        $rightReferral = Referral::where('placement_id', $userId)
            ->where('leg', 'right')
            ->with('user')
            ->first();

        // Recursively build left and right subtrees
        $leftTree = null;
        $rightTree = null;

        if ($leftReferral && $leftReferral->user) {
            $leftTree = $this->buildBinaryTree($leftReferral->user->id);
        }

        if ($rightReferral && $rightReferral->user) {
            $rightTree = $this->buildBinaryTree($rightReferral->user->id);
        }

        // Calculate counts for left and right legs
        $leftCount = $this->calculateLegCount($userId, 'left');
        $rightCount = $this->calculateLegCount($userId, 'right');

        // ✅ Initialize separate visited arrays for each leg
        $leftVisited = [];
        $rightVisited = [];

        // ✅ Calculate total PV for left and right legs with proper visited arrays
        $totalPvLeft = $this->sumLegPV($user, 'left', $leftVisited);
        $totalPvRight = $this->sumLegPV($user, 'right', $rightVisited);

        return [
            'id' => $user->id,
            'username' => $user->username ?? '',
            'fullname' => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')),
            'email' => $user->email ?? '',
            'mobile' => $user->mobile ?? '',
            'plan' => Plan::find($user->plan)->name ?? '',
            'personal_pv' => $user->personal_pv ?? 0,
            'uni_level' => $user->UniLevel ?? 0,
            'rank' => $user->rank ?? null,
            'gender' => $user->gender ?? null,
            'address' => [
                'address1' => $user->address1 ?? null,
                'address2' => $user->address2 ?? null,
                'city' => $user->city ?? null,
                'state' => $user->state ?? null,
                'country' => $user->country ?? null,
            ],
            'wallet_info' => [
                'e_wallet' => (float) ($user->e_wallet ?? 0),
                'purchased_wallet' => (float) ($user->purchased_wallet ?? 0),
                'earning_wallet' => (float) ($user->earning_wallet ?? 0),
                'incentive_wallet' => (float) ($user->incentive_wallet ?? 0),
            ],
            'pv_info' => [
                'total_pv' => (float) ($user->total_pv ?? 0),
                'last_paid_binary_pv' => (float) ($user->last_paid_binary_pv ?? 0),
                'repurchase_pv' => (float) ($user->repurchase_pv ?? 0),
            ],
            'left_count' => $leftCount,
            'right_count' => $rightCount,
            'total_pv_left' => $totalPvLeft,
            'total_pv_right' => $totalPvRight,
            'left' => $leftTree,
            'right' => $rightTree,
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
        ];
    }

    /**
     * Calculate count of users in a specific leg (fixed overcounting issue)
     */
    protected function calculateLegCount($userId, $leg, &$cache = [])
    {
        // Input validation
        if (!$userId || !in_array($leg, ['left', 'right'])) {
            return 0;
        }

        // Use cache to avoid recalculating same values
        $cacheKey = "{$userId}_{$leg}";
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        $count = 0;

        try {
            // Get ONLY the direct child in this specific leg
            $directChild = Referral::where('placement_id', $userId)
                ->where('leg', $leg)
                ->with('user')
                ->first(); // Get only the first/direct child in this leg

            if ($directChild && $directChild->user) {
                // Count this direct child
                $count = 1;

                // Then recursively count ALL descendants of this child (both legs)
                $count += $this->calculateLegCount($directChild->user->id, 'left', $cache);
                $count += $this->calculateLegCount($directChild->user->id, 'right', $cache);
            }
        } catch (\Exception $e) {
            Log::error("Error calculating leg count for user {$userId}, leg {$leg}: " . $e->getMessage());
            $count = 0;
        }

        // Cache the result
        $cache[$cacheKey] = $count;
        return $count;
    }

    /**
     * Calculate total PV for a specific leg (improved with error handling)
     */
    protected function sumLegPV(User $user, string $leg, array &$visited = []): int
    {
        if (!in_array($leg, ['left', 'right'], true)) {
            return 0;
        }

        $pv = 0;

        $downlines = $user->placementDownlines()
            ->where('leg', $leg)
            ->with(['user'])
            ->get();

        foreach ($downlines as $placement) {
            $downlineUser = $placement->user;
            if (!$downlineUser) {
                continue;
            }

            // ✅ Prevent double counting
            if (in_array($downlineUser->id, $visited, true)) {
                continue;
            }

            $visited[] = $downlineUser->id;

            $pv += (int) ($downlineUser->personal_pv ?? 0);
            $pv += $this->sumLegPV($downlineUser, $leg, $visited);
        }

        return (int) $pv;
    }

    /* Get usser' genealogy tree (for binary tree visualization)
 */
    public function getGenealogyTree(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not authenticated'
                ], 401);
            }

            // Optional: Allow getting tree for specific user (admin feature)
            $targetUserId = $request->query('user_id', $user->id);

            // Security check: Only allow viewing other users' trees if current user is admin
            if ($targetUserId != $user->id && !$user->is_admin) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view other user trees'
                ], 403);
            }

            // Validate target user exists
            if ($targetUserId != $user->id) {
                $targetUser = User::find($targetUserId);
                if (!$targetUser) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Target user not found'
                    ], 404);
                }
            }

            $tree = $this->buildBinaryTree($targetUserId);

            if (!$tree) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to build tree for this user'
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => 'Genealogy tree retrieved successfully',
                'data' => $tree,
                'meta' => [
                    'generated_at' => now()->toISOString(),
                    'target_user_id' => $targetUserId,
                    'requested_by' => $user->id
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving genealogy tree: ' . $e->getMessage(), [
                'user_id' => $user->id ?? null,
                'target_user_id' => $request->query('user_id'),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve genealogy tree',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Get tree statistics for a user
     */
    public function getTreeStatistics(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not authenticated'
                ], 401);
            }

            $targetUserId = $request->query('user_id', $user->id);

            // Security check
            if ($targetUserId != $user->id && !$user->is_admin) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to view other user statistics'
                ], 403);
            }

            $cache = [];
            $leftCount = $this->calculateLegCount($targetUserId, 'left', $cache);
            $rightCount = $this->calculateLegCount($targetUserId, 'right', $cache);

            $targetUser = User::find($targetUserId);
            if (!$targetUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Target user not found'
                ], 404);
            }

            $totalPvLeft = $this->sumLegPV($targetUser, 'left', $cache);
            $totalPvRight = $this->sumLegPV($targetUser, 'right', $cache);

            // Get direct placements count
            $directLeft = Referral::where('placement_id', $targetUserId)
                ->where('leg', 'left')
                ->count();
            $directRight = Referral::where('placement_id', $targetUserId)
                ->where('leg', 'right')
                ->count();

            // Get sponsored count
            $totalSponsored = Referral::where('sponsor_id', $targetUserId)->count();

            $statistics = [
                'user' => [
                    'id' => $targetUser->id,
                    'username' => $targetUser->username,
                    'fullname' => trim(($targetUser->first_name ?? '') . ' ' . ($targetUser->last_name ?? '')),
                ],
                'tree_counts' => [
                    'left_leg' => [
                        'total_count' => $leftCount,
                        'direct_count' => $directLeft,
                        'total_pv' => $totalPvLeft
                    ],
                    'right_leg' => [
                        'total_count' => $rightCount,
                        'direct_count' => $directRight,
                        'total_pv' => $totalPvRight
                    ],
                    'overall' => [
                        'total_downlines' => $leftCount + $rightCount,
                        'total_sponsored' => $totalSponsored,
                        'total_pv' => $totalPvLeft + $totalPvRight,
                        'balance_ratio' => $leftCount > 0 && $rightCount > 0
                            ? round(min($leftCount, $rightCount) / max($leftCount, $rightCount) * 100, 2)
                            : 0
                    ]
                ]
            ];

            return response()->json([
                'success' => true,
                'message' => 'Tree statistics retrieved successfully',
                'data' => $statistics
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving tree statistics: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve tree statistics',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Show available legs for a selected placement
     * Returns which legs (left/right) are available or used
     */
    public function getAvailableLegs(Request $request)
    {
        try {
            $request->validate([
                'placement_id' => 'required|integer|exists:users,id'
            ]);

            $placementId = $request->placement_id;

            // Check which legs are already occupied
            $existingPlacements = Referral::where('placement_id', $placementId)
                ->whereNotNull('leg')
                ->pluck('leg')
                ->toArray();

            $availableLegs = [];
            $usedLegs = [];

            // Check left leg
            if (in_array('left', $existingPlacements)) {
                $usedLegs[] = 'left';
            } else {
                $availableLegs[] = 'left';
            }

            // Check right leg
            if (in_array('right', $existingPlacements)) {
                $usedLegs[] = 'right';
            } else {
                $availableLegs[] = 'right';
            }

            // Get placement user details
            $placementUser = User::find($placementId);

            if (!$placementUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Placement user not found'
                ], 404);
            }

            // Get existing downlines for this placement
            $existingDownlines = Referral::where('placement_id', $placementId)
                ->with('user')
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Available legs retrieved successfully',
                'data' => [
                    'placement_user' => [
                        'id' => $placementUser->id,
                        'username' => $placementUser->username,
                        'fullname' => trim(($placementUser->first_name ?? '') . ' ' . ($placementUser->last_name ?? '')),
                        'email' => $placementUser->email,
                        'mobile' => $placementUser->mobile,
                        'plan' => $placementUser->plan,
                        'uni_level' => $placementUser->UniLevel,
                        'rank' => $placementUser->rank,
                        'gender' => $placementUser->gender,
                        'address' => [
                            'address1' => $placementUser->address1,
                            'address2' => $placementUser->address2,
                            'city' => $placementUser->city,
                            'state' => $placementUser->state,
                            'country' => $placementUser->country,
                        ],
                    ],
                    'available_legs' => $availableLegs,
                    'used_legs' => $usedLegs,
                    'can_place_left' => in_array('left', $availableLegs),
                    'can_place_right' => in_array('right', $availableLegs),
                    'existing_downlines' => $existingDownlines->map(function ($referral) {
                        return [
                            'user' => [
                                'id' => $referral->user->id,
                                'username' => $referral->user->username,
                                'fullname' => trim(($referral->user->first_name ?? '') . ' ' . ($referral->user->last_name ?? '')),
                                'email' => $referral->user->email,
                                'mobile' => $referral->user->mobile,
                                'plan' => $referral->user->plan,
                                'uni_level' => $referral->user->UniLevel,
                                'rank' => $referral->user->rank,
                                'gender' => $referral->user->gender,
                                'address' => [
                                    'address1' => $referral->user->address1,
                                    'address2' => $referral->user->address2,
                                    'city' => $referral->user->city,
                                    'state' => $referral->user->state,
                                    'country' => $referral->user->country,
                                ],
                            ],
                            'leg' => $referral->leg,
                            'level' => $referral->level
                        ];
                    })
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving available legs: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve available legs',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get all downlines (sponsored referrals) and placements for the authenticated user
     */
    public function getDownlines(Request $request)
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 401);
            }

            $search = $request->query('search');
            $type = $request->query('type', 'all'); // 'sponsored', 'placement', or 'all'

            $processedUserIds = collect();

            // Recursive function to get downlines
            $fetchDownlines = function ($userId, $level = 1) use (&$fetchDownlines, $search, $type, &$processedUserIds) {
                $query = Referral::query()
                    ->where(function ($q) use ($userId, $type) {
                        if ($type === 'sponsored' || $type === 'all') {
                            $q->orWhere('sponsor_id', $userId);
                        }
                        if ($type === 'placement' || $type === 'all') {
                            $q->orWhere('placement_id', $userId);
                        }
                    })
                    ->with(['user', 'sponsor', 'placement']);

                // Apply search filter if provided
                if ($search) {
                    $query->whereHas('user', function ($q) use ($search) {
                        $q->where('username', 'like', "%$search%")
                            ->orWhere('first_name', 'like', "%$search%")
                            ->orWhere('last_name', 'like', "%$search%")
                            ->orWhere('email', 'like', "%$search%");
                    });
                }

                $results = $query->get();
                $downlines = collect();

                foreach ($results as $referral) {
                    if ($processedUserIds->contains($referral->user->id)) {
                        continue;
                    }
                    $processedUserIds->push($referral->user->id);

                    $downlines->push([
                        'user' => [
                            'id' => $referral->user->id,
                            'username' => (string) ($referral->user->username ?? ''),
                            'fullname' => trim(((string) ($referral->user->first_name ?? '')) . ' ' . ((string) ($referral->user->last_name ?? ''))),
                            'email' => (string) ($referral->user->email ?? ''),
                            'mobile' => (string) ($referral->user->mobile ?? ''),
                            'plan' => $referral->user->plan,
                            'uni_level' => $referral->user->UniLevel,
                            'rank' => (string) ($referral->user->rank ?? ''),
                            'gender' => (string) ($referral->user->gender ?? ''),
                            'address' => [
                                'address1' => (string) ($referral->user->address1 ?? ''),
                                'address2' => (string) ($referral->user->address2 ?? ''),
                                'city' => (string) ($referral->user->city ?? ''),
                                'state' => (string) ($referral->user->state ?? ''),
                                'country' => (string) ($referral->user->country ?? ''),
                            ],
                        ],
                        'relationship_type' => $referral->sponsor_id == $userId ? 'sponsored' : 'placement',
                        'level' => $level,
                        'leg' => (string) ($referral->leg ?? ''),
                        'sponsored_by' => $referral->sponsor ? [
                            'id' => $referral->sponsor->id,
                            'username' => (string) ($referral->sponsor->username ?? ''),
                        ] : null,
                        'placed_under' => $referral->placement ? [
                            'id' => $referral->placement->id,
                            'username' => (string) ($referral->placement->username ?? ''),
                        ] : null,
                        'created_at' => $referral->created_at,
                    ]);

                    // Fetch child downlines recursively
                    $downlines = $downlines->concat($fetchDownlines($referral->user->id, $level + 1));
                }

                return $downlines;
            };

            // Start recursive fetch
            $downlines = $fetchDownlines($user->id);

            // Add self at the top
            $userReferral = Referral::where('user_id', $user->id)->first();
            $myself = [
                'user' => [
                    'id' => $user->id,
                    'username' => (string) ($user->username ?? ''),
                    'fullname' => trim(((string) ($user->first_name ?? '')) . ' ' . ((string) ($user->last_name ?? ''))),
                    'email' => (string) ($user->email ?? ''),
                    'mobile' => (string) ($user->mobile ?? ''),
                    'plan' => $user->plan,
                    'uni_level' => $user->UniLevel,
                    'rank' => (string) ($user->rank ?? ''),
                    'gender' => (string) ($user->gender ?? ''),
                    'address' => [
                        'address1' => (string) ($user->address1 ?? ''),
                        'address2' => (string) ($user->address2 ?? ''),
                        'city' => (string) ($user->city ?? ''),
                        'state' => (string) ($user->state ?? ''),
                        'country' => (string) ($user->country ?? ''),
                    ],
                ],
                'relationship_type' => 'self',
                'level' => $userReferral ? $userReferral->level : 0,
                'leg' => $userReferral ? (string) ($userReferral->leg ?? '') : null,
                'created_at' => $user->created_at,
            ];

            $finalResult = collect([$myself])->concat($downlines)->values();

            return response()->json([
                'success' => true,
                'message' => 'Downlines retrieved successfully',
                'data' => [
                    'summary' => [
                        'total_unique_downlines' => $downlines->count(),
                        'filter_type' => $type
                    ],
                    'downlines' => $finalResult
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving downlines: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve downlines',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get last 3 referrals for the authenticated user
     */
    public function getLastThreeReferrals(Request $request)
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 401);
            }

            $referrals = Referral::where('sponsor_id', $user->id)
                ->with('user')
                ->latest()
                ->take(3)
                ->get();

            $result = $referrals->map(function ($referral) {
                return [
                    'user' => [
                        'id' => $referral->user->id,
                        'username' => $referral->user->username,
                        'fullname' => trim(($referral->user->first_name ?? '') . ' ' . ($referral->user->last_name ?? '')),
                        'email' => $referral->user->email,
                        'mobile' => $referral->user->mobile,
                        'plan' => $referral->user->plan,
                        'uni_level' => $referral->user->UniLevel,
                        'rank' => $referral->user->rank,
                        'gender' => $referral->user->gender,
                        'address' => [
                            'address1' => $referral->user->address1,
                            'address2' => $referral->user->address2,
                            'city' => $referral->user->city,
                            'state' => $referral->user->state,
                            'country' => $referral->user->country,
                        ],
                        'created_at' => $referral->created_at,
                    ],
                    'level' => $referral->level,
                    'leg' => $referral->leg,
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Last 3 referrals retrieved successfully',
                'data' => $result
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving last three referrals: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve last three referrals',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create a new referral placement
     */
    public function createReferral(Request $request)
    {
        try {
            $request->validate([
                'user_id' => 'required|integer|exists:users,id',
                'sponsor_id' => 'required|integer|exists:users,id',
                'placement_id' => 'required|integer|exists:users,id',
                'leg' => 'required|in:left,right',
                'level' => 'required|integer|min:1'
            ]);

            // Check if the leg is available
            $existingPlacement = Referral::where('placement_id', $request->placement_id)
                ->where('leg', $request->leg)
                ->first();

            if ($existingPlacement) {
                return response()->json([
                    'success' => false,
                    'message' => 'The selected leg is already occupied'
                ], 400);
            }

            // Check if user is already referred
            $existingReferral = Referral::where('user_id', $request->user_id)->first();
            if ($existingReferral) {
                return response()->json([
                    'success' => false,
                    'message' => 'User is already referred'
                ], 400);
            }

            // Create the referral
            $referral = Referral::create([
                'user_id' => $request->user_id,
                'sponsor_id' => $request->sponsor_id,
                'placement_id' => $request->placement_id,
                'leg' => $request->leg,
                'level' => $request->level
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Referral created successfully',
                'data' => $referral->load('user', 'sponsor', 'placement')
            ]);
        } catch (\Exception $e) {
            Log::error('Error creating referral: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to create referral',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get all users that can be used as placements
     */
    public function getAvailablePlacements(Request $request)
    {
        try {
            $user = $request->user();

            // Get all users except the current user
            $users = User::where('id', '!=', $user->id)
                ->where('enabled', 1)
                ->select('id', 'username', 'first_name', 'last_name', 'email')
                ->get();

            $result = $users->map(function ($user) {
                // Check available legs for each user
                $existingPlacements = Referral::where('placement_id', $user->id)
                    ->whereNotNull('leg')
                    ->pluck('leg')
                    ->toArray();

                $availableLegs = [];
                if (!in_array('left', $existingPlacements)) {
                    $availableLegs[] = 'left';
                }
                if (!in_array('right', $existingPlacements)) {
                    $availableLegs[] = 'right';
                }

                return [
                    'id' => $user->id,
                    'username' => $user->username,
                    'fullname' => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')),
                    'email' => $user->email,
                    'mobile' => $user->mobile,
                    'plan' => $user->plan,
                    'uni_level' => $user->UniLevel,
                    'rank' => $user->rank,
                    'gender' => $user->gender,
                    'address' => [
                        'address1' => $user->address1,
                        'address2' => $user->address2,
                        'city' => $user->city,
                        'state' => $user->state,
                        'country' => $user->country,
                    ],
                    'available_legs' => $availableLegs,
                    'can_place' => !empty($availableLegs)
                ];
            })->filter(function ($user) {
                return $user['can_place']; // Only return users with available placement spots
            })->values();

            return response()->json([
                'success' => true,
                'message' => 'Available placements retrieved successfully',
                'data' => $result
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving available placements: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve available placements',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function bonusHistory(Request $request)
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 401);
            }

            // Get query parameters for filtering
            $transactionType = $request->query('type');
            $startDate = $request->query('start_date');
            $endDate = $request->query('end_date');
            $perPage = $request->query('per_page', 15); // Default 15 records per page

            // Build the query properly - fixed the logic issue
            $query = Transaction::where('user_id', $user->id);

            // Add transaction type filter if specified
            if ($transactionType) {
                $query->where('transaction_type', $transactionType);
            } else {
                // Only get bonus-related transactions if no specific type is requested
                $query->where(function ($q) {
                    $q->where('transaction_type', 'direct_bonus')
                        ->orWhere('transaction_type', 'indirect_bonus')
                        ->orWhere('transaction_type', 'registration');
                });
            }

            // Add date range filter if provided
            if ($startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            }
            if ($endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            }

            // Get paginated results
            $paginatedHistory = $query->orderBy('created_at', 'desc')
                ->paginate($perPage);

            // Format the response data
            $formattedTransactions = $paginatedHistory->getCollection()->map(function ($transaction) {
                return [
                    'id' => $transaction->id,
                    'transaction_type' => $transaction->transaction_type,
                    'amount' => (float) $transaction->amount,
                    'description' => $transaction->description ?? '',
                    'status' => $transaction->status ?? 'completed',
                    'reference' => $transaction->reference ?? null,
                    'balance_before' => (float) ($transaction->balance_before ?? 0),
                    'balance_after' => (float) ($transaction->balance_after ?? 0),
                    'created_at' => $transaction->created_at,
                    'formatted_date' => $transaction->created_at->format('M d, Y h:i A'),
                    'formatted_amount' => number_format($transaction->amount, 2),
                ];
            });

            // Calculate summary statistics from current page data
            $totalBonus = $formattedTransactions->where('amount', '>', 0)->sum('amount');
            $totalDeductions = abs($formattedTransactions->where('amount', '<', 0)->sum('amount'));

            // Group by transaction type for summary
            $summaryByType = $formattedTransactions->groupBy('transaction_type')->map(function ($group, $type) {
                return [
                    'type' => $type,
                    'count' => $group->count(),
                    'total_amount' => $group->sum('amount'),
                    'latest_date' => $group->max('created_at')
                ];
            })->values();

            // Get overall statistics (not just current page)
            $overallStats = $this->getOverallBonusStats($user->id, $transactionType, $startDate, $endDate);

            return response()->json([
                'success' => true,
                'message' => 'Bonus history retrieved successfully',
                'data' => [
                    'transactions' => $formattedTransactions,
                    'pagination' => [
                        'current_page' => $paginatedHistory->currentPage(),
                        'last_page' => $paginatedHistory->lastPage(),
                        'per_page' => $paginatedHistory->perPage(),
                        'total' => $paginatedHistory->total(),
                        'from' => $paginatedHistory->firstItem(),
                        'to' => $paginatedHistory->lastItem(),
                        'has_more_pages' => $paginatedHistory->hasMorePages(),
                        'prev_page_url' => $paginatedHistory->previousPageUrl(),
                        'next_page_url' => $paginatedHistory->nextPageUrl(),
                    ],
                    'summary' => [
                        'current_page' => [
                            'total_bonus_earned' => (float) $totalBonus,
                            'total_deductions' => (float) $totalDeductions,
                            'net_amount' => (float) ($totalBonus - $totalDeductions),
                            'transaction_count' => $formattedTransactions->count(),
                        ],
                        'overall' => $overallStats,
                        'filters_applied' => [
                            'transaction_type' => $transactionType,
                            'date_range' => [
                                'from' => $startDate,
                                'to' => $endDate
                            ]
                        ]
                    ],
                    'summary_by_type' => $summaryByType
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving bonus history: ' . $e->getMessage(), [
                'user_id' => $user->id ?? null,
                'query_params' => $request->query(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve bonus history',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Get overall bonus statistics (not limited to current page)
     */
    private function getOverallBonusStats($userId, $transactionType = null, $startDate = null, $endDate = null)
    {
        $query = Transaction::where('user_id', $userId);

        // Apply same filters as main query
        if ($transactionType) {
            $query->where('transaction_type', $transactionType);
        } else {
            $query->where(function ($q) {
                $q->orWhere('transaction_type', 'direct_bonus')
                    ->orWhere('transaction_type', 'indirect_bonus')
                    ->orWhere('transaction_type', 'rank_achievement')
                    ->orWhere('transaction_type', 'fast_start_promo')
                    ->orWhere('transaction_type', 'rank_bonus')
                    ->orWhere('transaction_type', 'binary_pairing_bonus')
                    ->orWhere('transaction_type', 'matching_bonus')
                    ->orWhere('transaction_type', 'milestone_bonus')
                    ->orWhere('transaction_type', 'loyalty_bonus')
                    ->orWhere('transaction_type', 'registration');
            });
        }

        if ($startDate) {
            $query->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $query->whereDate('created_at', '<=', $endDate);
        }

        $allTransactions = $query->get();

        $totalBonus = $allTransactions->where('amount', '>', 0)->sum('amount');
        $totalDeductions = abs($allTransactions->where('amount', '<', 0)->sum('amount'));

        return [
            'total_bonus_earned' => (float) $totalBonus,
            'total_deductions' => (float) $totalDeductions,
            'net_amount' => (float) ($totalBonus - $totalDeductions),
            'total_transaction_count' => $allTransactions->count(),
        ];
    }


    public function getDownlinesId(Request $request, $id)
    {
        try {
            $user = User::find($id);
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 401);
            }

            $search = $request->query('search');
            $type = $request->query('type', 'all'); // 'sponsored', 'placement', or 'all'

            $processedUserIds = collect();

            // Recursive function to get downlines
            $fetchDownlines = function ($userId, $level = 1) use (&$fetchDownlines, $search, $type, &$processedUserIds) {
                $query = Referral::query()
                    ->where(function ($q) use ($userId, $type) {
                        if ($type === 'sponsored' || $type === 'all') {
                            $q->orWhere('sponsor_id', $userId);
                        }
                        if ($type === 'placement' || $type === 'all') {
                            $q->orWhere('placement_id', $userId);
                        }
                    })
                    ->with(['user', 'sponsor', 'placement']);

                // Apply search filter if provided
                if ($search) {
                    $query->whereHas('user', function ($q) use ($search) {
                        $q->where('username', 'like', "%$search%")
                            ->orWhere('first_name', 'like', "%$search%")
                            ->orWhere('last_name', 'like', "%$search%")
                            ->orWhere('email', 'like', "%$search%");
                    });
                }

                $results = $query->get();
                $downlines = collect();

                foreach ($results as $referral) {
                    if ($processedUserIds->contains($referral->user->id)) {
                        continue;
                    }
                    $processedUserIds->push($referral->user->id);

                    $downlines->push([
                        'user' => [
                            'id' => $referral->user->id,
                            'username' => (string) ($referral->user->username ?? ''),
                            'fullname' => trim(((string) ($referral->user->first_name ?? '')) . ' ' . ((string) ($referral->user->last_name ?? ''))),
                            'email' => (string) ($referral->user->email ?? ''),
                            'mobile' => (string) ($referral->user->mobile ?? ''),
                            'plan' => $referral->user->plan,
                            'uni_level' => $referral->user->UniLevel,
                            'rank' => (string) ($referral->user->rank ?? ''),
                            'gender' => (string) ($referral->user->gender ?? ''),
                            'address' => [
                                'address1' => (string) ($referral->user->address1 ?? ''),
                                'address2' => (string) ($referral->user->address2 ?? ''),
                                'city' => (string) ($referral->user->city ?? ''),
                                'state' => (string) ($referral->user->state ?? ''),
                                'country' => (string) ($referral->user->country ?? ''),
                            ],
                        ],
                        'relationship_type' => $referral->sponsor_id == $userId ? 'sponsored' : 'placement',
                        'level' => $level,
                        'leg' => (string) ($referral->leg ?? ''),
                        'sponsored_by' => $referral->sponsor ? [
                            'id' => $referral->sponsor->id,
                            'username' => (string) ($referral->sponsor->username ?? ''),
                        ] : null,
                        'placed_under' => $referral->placement ? [
                            'id' => $referral->placement->id,
                            'username' => (string) ($referral->placement->username ?? ''),
                        ] : null,
                        'created_at' => $referral->created_at,
                    ]);

                    // Fetch child downlines recursively
                    $downlines = $downlines->concat($fetchDownlines($referral->user->id, $level + 1));
                }

                return $downlines;
            };

            // Start recursive fetch
            $downlines = $fetchDownlines($user->id);

            // Add self at the top
            $userReferral = Referral::where('user_id', $user->id)->first();
            $myself = [
                'user' => [
                    'id' => $user->id,
                    'username' => (string) ($user->username ?? ''),
                    'fullname' => trim(((string) ($user->first_name ?? '')) . ' ' . ((string) ($user->last_name ?? ''))),
                    'email' => (string) ($user->email ?? ''),
                    'mobile' => (string) ($user->mobile ?? ''),
                    'plan' => $user->plan,
                    'uni_level' => $user->UniLevel,
                    'rank' => (string) ($user->rank ?? ''),
                    'gender' => (string) ($user->gender ?? ''),
                    'address' => [
                        'address1' => (string) ($user->address1 ?? ''),
                        'address2' => (string) ($user->address2 ?? ''),
                        'city' => (string) ($user->city ?? ''),
                        'state' => (string) ($user->state ?? ''),
                        'country' => (string) ($user->country ?? ''),
                    ],
                ],
                'relationship_type' => 'self',
                'level' => $userReferral ? $userReferral->level : 0,
                'leg' => $userReferral ? (string) ($userReferral->leg ?? '') : null,
                'created_at' => $user->created_at,
            ];

            $finalResult = collect([$myself])->concat($downlines)->values();

            return response()->json([
                'success' => true,
                'message' => 'Downlines retrieved successfully',
                'data' => [
                    'summary' => [
                        'total_unique_downlines' => $downlines->count(),
                        'filter_type' => $type
                    ],
                    'downlines' => $finalResult
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving downlines: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve downlines',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    public function getDirectSponsoredReferrals(Request $request)
    {
        try {
            $user = $request->user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized',
                ], 401);
            }

            $search = $request->query('search');
            $perPage = $request->query('per_page', 10); // default 10 per page

            // Get only direct sponsored referrals (level 1) with user + placement
            $query = Referral::with(['user', 'placement'])
                ->where('sponsor_id', $user->id)
                ->where('level', 1);

            // Apply search filter if provided
            if ($search) {
                $query->whereHas('user', function ($q) use ($search) {
                    $q->where('username', 'like', "%$search%")
                        ->orWhere('first_name', 'like', "%$search%")
                        ->orWhere('last_name', 'like', "%$search%")
                        ->orWhere('email', 'like', "%$search%");
                });
            }

            // Paginate referrals
            $referrals = $query->paginate($perPage);

            $sponsoredUsers = collect();

            foreach ($referrals as $referral) {
                $plan = \App\Models\Plan::find($referral->user->plan); // fetch plan from plan table

                $sponsoredUsers->push([
                    'user' => [
                        'id' => $referral->user->id,
                        'username' => $referral->user->username,
                        'fullname' => trim(($referral->user->first_name ?? '') . ' ' . ($referral->user->last_name ?? '')),
                        'email' => $referral->user->email,
                        'mobile' => $referral->user->mobile,
                        'plan' => $plan ? [
                            'id' => $plan->id,
                            'name' => $plan->name,
                            'amount' => $plan->amount,
                            'pv' => $plan->pv,
                        ] : null,
                        'uni_level' => $referral->user->UniLevel,
                        'rank' => $referral->user->rank,
                        'gender' => $referral->user->gender,
                        'address' => [
                            'address1' => $referral->user->address1,
                            'address2' => $referral->user->address2,
                            'city' => $referral->user->city,
                            'state' => $referral->user->state,
                            'country' => $referral->user->country,
                        ],
                    ],
                    'relationship_type' => 'sponsored',
                    'level' => 1,
                    'leg' => $referral->leg,
                    'sponsored_by' => [
                        'id' => $user->id,
                        'username' => $user->username,
                    ],
                    'placed_under' => $referral->placement ? [
                        'id' => $referral->placement->id,
                        'username' => $referral->placement->username,
                    ] : null,
                    'created_at' => $referral->created_at,
                ]);
            }

            // Add self at the top
            $userReferral = Referral::where('user_id', $user->id)->first();
            $selfPlan = \App\Models\Plan::find($user->plan);

            $myself = [
                'user' => [
                    'id' => $user->id,
                    'username' => $user->username,
                    'fullname' => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')),
                    'email' => $user->email,
                    'mobile' => $user->mobile,
                    'plan' => $selfPlan ? [
                        'id' => $selfPlan->id,
                        'name' => $selfPlan->name,
                        'amount' => $selfPlan->amount,
                        'pv' => $selfPlan->pv,
                    ] : null,
                    'uni_level' => $user->UniLevel,
                    'rank' => $user->rank,
                    'gender' => $user->gender,
                    'address' => [
                        'address1' => $user->address1,
                        'address2' => $user->address2,
                        'city' => $user->city,
                        'state' => $user->state,
                        'country' => $user->country,
                    ],
                ],
                'relationship_type' => 'self',
                'level' => $userReferral ? $userReferral->level : 0,
                'leg' => $userReferral ? $userReferral->leg : null,
                'created_at' => $user->created_at,
            ];

            // Combine self + paginated referrals
            $finalResult = collect([$myself])->concat($sponsoredUsers)->values();

            return response()->json([
                'success' => true,
                'message' => 'Direct sponsored referrals retrieved successfully',
                'data' => [
                    'summary' => [
                        'total_direct_sponsored' => $query->count(),
                    ],
                    'downlines' => $finalResult,
                    'pagination' => [
                        'current_page' => $referrals->currentPage(),
                        'last_page' => $referrals->lastPage(),
                        'per_page' => $referrals->perPage(),
                        'total' => $referrals->total(),
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving direct sponsored referrals: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve sponsored referrals',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
