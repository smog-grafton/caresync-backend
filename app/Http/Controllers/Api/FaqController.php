<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class FaqController extends Controller
{

    /**
     * Get FAQs filtered by user role and category.
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            // Get user's primary role slug using the role accessor
            $role = $user->role ?? 'caregiver';

            $query = Faq::visibleToRole($role);

            // Filter by category if provided
            if ($request->has('category') && $request->category) {
                $query->where('category', $request->category);
            }

            // Search functionality
            if ($request->has('search') && $request->search) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('question', 'like', "%{$search}%")
                      ->orWhere('answer', 'like', "%{$search}%");
                });
            }

            $faqs = $query->orderBy('category')
                         ->orderBy('order')
                         ->orderBy('created_at', 'desc')
                         ->get();

            // Group by category for frontend
            $grouped = $faqs->groupBy('category')->map(function ($items, $category) {
                return [
                    'id' => $category,
                    'title' => ucfirst(str_replace('_', ' ', $category)),
                    'subtitle' => 'Frequently asked questions about ' . str_replace('_', ' ', $category),
                    'icon' => $this->getCategoryIcon($category),
                    'questionsAnswers' => $items->map(function ($faq) {
                        return [
                            'id' => (string)$faq->id,
                            'question' => $faq->question,
                            'answer' => $faq->answer,
                        ];
                    })->values()->toArray(),
                ];
            })->values();

            return response()->json([
                'success' => true,
                'data' => $grouped,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch FAQs: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch FAQs',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get all FAQs for admin management (ungrouped, with full details).
     */
    public function adminIndex(Request $request)
    {
        try {
            $user = $request->user();

            // Only facility admins can access admin FAQ list
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. Only facility administrators can access this endpoint.',
                ], 403);
            }

            $query = Faq::query();

            // Filter by category if provided
            if ($request->has('category') && $request->category) {
                $query->where('category', $request->category);
            }

            // Search functionality
            if ($request->has('search') && $request->search) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('question', 'like', "%{$search}%")
                      ->orWhere('answer', 'like', "%{$search}%");
                });
            }

            $faqs = $query->orderBy('category')
                         ->orderBy('order')
                         ->orderBy('created_at', 'desc')
                         ->get();

            return response()->json([
                'success' => true,
                'data' => $faqs,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch admin FAQs: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch FAQs',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get categories list.
     */
    public function categories(Request $request)
    {
        try {
            $user = $request->user();
            // Get user's primary role slug using the role accessor
            $role = $user->role ?? 'caregiver';

            $categories = Faq::visibleToRole($role)
                ->select('category')
                ->distinct()
                ->pluck('category')
                ->map(function ($cat) {
                    return [
                        'value' => $cat,
                        'label' => ucfirst(str_replace('_', ' ', $cat)),
                        'icon' => $this->getCategoryIcon($cat),
                    ];
                })
                ->values();

            return response()->json([
                'success' => true,
                'data' => $categories,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch FAQ categories: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch categories',
            ], 500);
        }
    }

    /**
     * Create a new FAQ (Business Admin only).
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Only facility admins can create FAQs
        if (!$user->isFacilityAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only facility administrators can create FAQs.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'question' => 'required|string|max:500',
            'answer' => 'required|string',
            'category' => 'required|string|in:getting_started,care_plans,visits,medications,incidents,billing,staff,security',
            'role_visibility' => 'nullable|array',
            'role_visibility.*' => 'string|in:facility_admin,supervisor,nurse,caregiver,doctor,all',
            'order' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $faq = Faq::create([
                'question' => $request->question,
                'answer' => $request->answer,
                'category' => $request->category,
                'role_visibility' => $request->role_visibility ?? ['all'],
                'created_by' => $user->id,
                'order' => $request->order ?? 0,
                'is_active' => true,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'FAQ created successfully',
                'data' => $faq,
            ], 201);
        } catch (\Exception $e) {
            Log::error('Failed to create FAQ: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create FAQ',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update an existing FAQ (Business Admin only).
     */
    public function update(Request $request, Faq $faq)
    {
        $user = $request->user();

        // Only facility admins can update FAQs
        if (!$user->isFacilityAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only facility administrators can update FAQs.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'question' => 'sometimes|required|string|max:500',
            'answer' => 'sometimes|required|string',
            'category' => 'sometimes|required|string|in:getting_started,care_plans,visits,medications,incidents,billing,staff,security',
            'role_visibility' => 'nullable|array',
            'role_visibility.*' => 'string|in:facility_admin,supervisor,nurse,caregiver,doctor,all',
            'order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $faq->update($request->only([
                'question', 'answer', 'category', 'role_visibility', 'order', 'is_active'
            ]));

            return response()->json([
                'success' => true,
                'message' => 'FAQ updated successfully',
                'data' => $faq,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to update FAQ: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update FAQ',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete an FAQ (Business Admin only).
     */
    public function destroy(Request $request, Faq $faq)
    {
        $user = $request->user();

        // Only facility admins can delete FAQs
        if (!$user->isFacilityAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Only facility administrators can delete FAQs.',
            ], 403);
        }

        try {
            $faq->delete();

            return response()->json([
                'success' => true,
                'message' => 'FAQ deleted successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete FAQ: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete FAQ',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get icon for category.
     */
    private function getCategoryIcon(string $category): string
    {
        $icons = [
            'getting_started' => 'tabler-rocket',
            'care_plans' => 'tabler-clipboard-check',
            'visits' => 'tabler-calendar-event',
            'medications' => 'tabler-pill',
            'incidents' => 'tabler-alert-triangle',
            'billing' => 'tabler-file-dollar',
            'staff' => 'tabler-users',
            'security' => 'tabler-lock',
        ];

        return $icons[$category] ?? 'tabler-help-circle';
    }
}
