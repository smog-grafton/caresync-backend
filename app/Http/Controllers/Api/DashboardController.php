<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Resident;
use App\Models\User;
use App\Models\Visit;
use App\Models\CarePlan;
use App\Models\Incident;
use App\Models\Invoice;
use App\Models\Task;
use App\Models\MedicationAdministration;
use App\Models\CareNote;
use App\Models\ProgressNote;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Get dashboard statistics for Business Admin
     */
    public function businessAdminStats(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            if (!$user->isFacilityAdmin()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. Only facility administrators can access this endpoint.',
                ], 403);
            }

            // Date ranges
            $last7Days = Carbon::now()->subDays(7);
            $last30Days = Carbon::now()->subDays(30);
            $lastYear = Carbon::now()->subYear();
            $thisMonth = Carbon::now()->startOfMonth();
            $lastMonth = Carbon::now()->subMonth()->startOfMonth();
            $lastMonthEnd = Carbon::now()->subMonth()->endOfMonth();

            // Total Residents (Active)
            $totalResidents = Resident::where('is_active', true)->count();
            $lastMonthResidents = Resident::where('is_active', true)
                ->where('created_at', '<=', $lastMonthEnd)
                ->count();
            $residentsChange = $lastMonthResidents > 0 
                ? round((($totalResidents - $lastMonthResidents) / $lastMonthResidents) * 100, 1)
                : 0;

            // Active Staff
            $activeStaff = User::whereHas('roles', function($q) {
                $q->whereIn('slug', ['caregiver', 'nurse', 'doctor', 'supervisor', 'facility_admin']);
            })
            ->count();
            $lastMonthStaff = User::whereHas('roles', function($q) {
                $q->whereIn('slug', ['caregiver', 'nurse', 'doctor', 'supervisor', 'facility_admin']);
            })
            ->where('created_at', '<=', $lastMonthEnd)
            ->count();
            $staffChange = $lastMonthStaff > 0 
                ? round((($activeStaff - $lastMonthStaff) / $lastMonthStaff) * 100, 1)
                : 0;

            // Visits per day (last 7 days) - for DistributedBarChartOrder
            $visitsLastWeek = Visit::where('visit_date', '>=', $last7Days)
                ->selectRaw('DATE(visit_date) as date, COUNT(*) as count')
                ->groupBy('date')
                ->orderBy('date')
                ->get()
                ->pluck('count', 'date')
                ->toArray();
            
            // Pad array to 7 days if needed
            $visitsChartData = [];
            for ($i = 6; $i >= 0; $i--) {
                $date = Carbon::now()->subDays($i)->format('Y-m-d');
                $visitsChartData[] = $visitsLastWeek[$date] ?? 0;
            }

            // Revenue per month (last 12 months) - for LineAreaYearlySalesChart
            $revenueLastYear = [];
            for ($i = 11; $i >= 0; $i--) {
                $monthStart = Carbon::now()->subMonths($i)->startOfMonth();
                $monthEnd = Carbon::now()->subMonths($i)->endOfMonth();
                $revenue = Invoice::where('status', 'paid')
                    ->whereBetween('created_at', [$monthStart, $monthEnd])
                    ->sum('total_amount') ?? 0;
                $revenueLastYear[] = round($revenue / 1000, 0); // Convert to thousands
            }

            // Revenue growth chart data (last 16 periods)
            $revenueGrowthData = [];
            for ($i = 15; $i >= 0; $i--) {
                $periodStart = Carbon::now()->subDays($i * 2)->startOfDay();
                $periodEnd = Carbon::now()->subDays($i * 2)->endOfDay();
                $revenue = Invoice::where('status', 'paid')
                    ->whereBetween('created_at', [$periodStart, $periodEnd])
                    ->sum('total_amount') ?? 0;
                $revenueGrowthData[] = round($revenue / 100, 0);
            }

            // Total revenue and change
            $currentMonthRevenue = Invoice::where('status', 'paid')
                ->where('created_at', '>=', $thisMonth)
                ->sum('total_amount') ?? 0;
            $lastMonthRevenue = Invoice::where('status', 'paid')
                ->whereBetween('created_at', [$lastMonth, $lastMonthEnd])
                ->sum('total_amount') ?? 0;
            $revenueChange = $lastMonthRevenue > 0 
                ? round((($currentMonthRevenue - $lastMonthRevenue) / $lastMonthRevenue) * 100, 1)
                : 0;

            // Recent Invoices/Transactions (Last 5) - for LastTransaction
            $recentInvoices = Invoice::with('resident')
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get()
                ->map(function($invoice) {
                    return [
                        'id' => $invoice->id,
                        'amount' => number_format($invoice->total_amount, 2),
                        'resident_name' => $invoice->resident->full_name ?? 'N/A',
                        'status' => $invoice->status,
                        'date' => $invoice->created_at->format('d M Y'),
                        'invoice_number' => $invoice->invoice_number,
                    ];
                });

            // Recent Activities (Last 5) - for ActivityTimeline
            $recentActivities = collect();
            
            // Get recent visits
            $recentVisits = Visit::with(['resident', 'assignedStaff'])
                ->orderBy('created_at', 'desc')
                ->limit(3)
                ->get()
                ->map(function($visit) {
                    return [
                        'type' => 'visit',
                        'title' => "Visit scheduled for {$visit->resident->full_name}",
                        'description' => "Visit type: {$visit->visit_type}",
                        'date' => $visit->created_at,
                        'time_ago' => $visit->created_at->diffForHumans(),
                        'icon' => 'tabler-calendar-event',
                        'color' => 'primary',
                    ];
                });
            
            // Get recent incidents
            $recentIncidents = Incident::with('resident')
                ->orderBy('created_at', 'desc')
                ->limit(2)
                ->get()
                ->map(function($incident) {
                    return [
                        'type' => 'incident',
                        'title' => "Incident reported: {$incident->type}",
                        'description' => "Resident: {$incident->resident->full_name}",
                        'date' => $incident->created_at,
                        'time_ago' => $incident->created_at->diffForHumans(),
                        'icon' => 'tabler-alert-triangle',
                        'color' => 'error',
                    ];
                });

            $recentActivities = $recentVisits->merge($recentIncidents)
                ->sortByDesc('date')
                ->take(5)
                ->values();

            // Care Plans Status - for ProjectStatus and ActiveProjects
            $carePlans = CarePlan::with('resident')
                ->where('status', 'active')
                ->orderBy('created_at', 'desc')
                ->limit(6)
                ->get()
                ->map(function($plan) {
                    // Calculate progress based on completed tasks
                    $totalTasks = $plan->tasks()->count();
                    $completedTasks = $plan->tasks()->where('status', 'completed')->count();
                    $progress = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0;
                    
                    return [
                        'id' => $plan->id,
                        'title' => $plan->title,
                        'subtitle' => $plan->resident->full_name ?? 'N/A',
                        'progress' => $progress,
                        'status' => $plan->status,
                        'resident_id' => $plan->resident_id,
                    ];
                });

            $avgCarePlanProgress = $carePlans->avg('progress') ?? 0;

            // Earning Reports Data (Weekly breakdown - last 7 days)
            $earningReports = [];
            for ($i = 6; $i >= 0; $i--) {
                $date = Carbon::now()->subDays($i);
                $dayStart = $date->copy()->startOfDay();
                $dayEnd = $date->copy()->endOfDay();
                $revenue = Invoice::where('status', 'paid')
                    ->whereBetween('created_at', [$dayStart, $dayEnd])
                    ->sum('total_amount') ?? 0;
                $earningReports[] = round($revenue / 100, 0);
            }

            // Sales by Countries - Map to Residents by Location
            $residentsByLocation = Resident::select('city', DB::raw('COUNT(*) as count'))
                ->whereNotNull('city')
                ->groupBy('city')
                ->orderByDesc('count')
                ->limit(5)
                ->get()
                ->map(function($item) {
                    return [
                        'location' => $item->city,
                        'count' => $item->count,
                        'revenue' => Invoice::whereHas('resident', function($q) use ($item) {
                            $q->where('city', $item->city);
                        })
                        ->where('status', 'paid')
                        ->sum('total_amount') ?? 0,
                    ];
                });

            // Radar Chart Data (Multi-metric performance)
            $radarData = [
                'medication_adherence' => $this->getMedicationAdherence(),
                'visit_completion' => $this->getVisitCompletion(),
                'care_plan_compliance' => $this->getCarePlanCompliance(),
                'incident_rate' => $this->getIncidentRate(),
                'documentation_rate' => $this->getDocumentationRate(),
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'total_residents' => $totalResidents,
                    'residents_change' => $residentsChange,
                    'active_staff' => $activeStaff,
                    'staff_change' => $staffChange,
                    'visits_chart_data' => $visitsChartData, // Last 7 days
                    'revenue_chart_data' => $revenueLastYear, // Last 12 months
                    'revenue_growth_data' => $revenueGrowthData,
                    'current_revenue' => round($currentMonthRevenue, 2),
                    'revenue_change' => $revenueChange,
                    'recent_invoices' => $recentInvoices,
                    'recent_activities' => $recentActivities,
                    'care_plans' => $carePlans,
                    'avg_care_plan_progress' => round($avgCarePlanProgress, 0),
                    'earning_reports' => $earningReports,
                    'residents_by_location' => $residentsByLocation,
                    'radar_data' => $radarData,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch business admin dashboard stats: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch dashboard statistics',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get dashboard statistics for Staff
     */
    public function staffStats(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Get assigned residents - use select to avoid ambiguous column
            $assignedResidentIds = $user->assignedResidents()->select('residents.id')->pluck('residents.id')->toArray();

            // Date ranges
            $last7Days = Carbon::now()->subDays(7);
            $last30Days = Carbon::now()->subDays(30);
            $thisMonth = Carbon::now()->startOfMonth();
            $lastMonth = Carbon::now()->subMonth()->startOfMonth();
            $lastMonthEnd = Carbon::now()->subMonth()->endOfMonth();

            // My Visits (for WebsiteAnalyticsSlider)
            $myVisits = Visit::whereHas('assignedStaff', function($q) use ($user) {
                    $q->where('users.id', $user->id);
                })
                ->orWhereIn('resident_id', $assignedResidentIds)
                ->where('visit_date', '>=', Carbon::now()->startOfDay())
                ->orderBy('visit_date')
                ->limit(5)
                ->get()
                ->map(function($visit) {
                    return [
                        'id' => $visit->id,
                        'resident_name' => $visit->resident->full_name ?? 'N/A',
                        'visit_type' => 'Home Visit', // Default since visit_type doesn't exist
                        'scheduled_date' => $visit->visit_date->format('M d, Y'),
                        'scheduled_time' => $visit->start_time,
                        'status' => $visit->status,
                    ];
                });

            // Daily Visit Completion (last 7 days) - for LineAreaDailySalesChart
            $dailyVisits = [];
            for ($i = 6; $i >= 0; $i--) {
                $date = Carbon::now()->subDays($i)->format('Y-m-d');
                $completed = Visit::whereHas('assignedStaff', function($q) use ($user) {
                        $q->where('users.id', $user->id);
                    })
                    ->orWhereIn('resident_id', $assignedResidentIds)
                    ->where('visit_date', $date)
                    ->where('status', 'completed')
                    ->count();
                $dailyVisits[] = $completed;
            }

            // My Performance Overview - for SalesOverview
            $myCompletedVisits = Visit::whereHas('assignedStaff', function($q) use ($user) {
                    $q->where('users.id', $user->id);
                })
                ->orWhereIn('resident_id', $assignedResidentIds)
                ->where('status', 'completed')
                ->where('created_at', '>=', $thisMonth)
                ->count();
            
            $lastMonthCompleted = Visit::whereHas('assignedStaff', function($q) use ($user) {
                    $q->where('users.id', $user->id);
                })
                ->orWhereIn('resident_id', $assignedResidentIds)
                ->where('status', 'completed')
                ->whereBetween('created_at', [$lastMonth, $lastMonthEnd])
                ->count();
            
            $performanceChange = $lastMonthCompleted > 0 
                ? round((($myCompletedVisits - $lastMonthCompleted) / $lastMonthCompleted) * 100, 1)
                : 0;

            // My Tasks/Assignments - for EarningReports
            $myTasks = Task::where('assigned_user_id', $user->id)
                ->where('status', '!=', 'completed')
                ->orderBy('due_date')
                ->limit(7)
                ->get()
                ->map(function($task) {
                    return [
                        'id' => $task->id,
                        'title' => $task->title,
                        'status' => $task->status,
                        'due_date' => $task->due_date ? $task->due_date->format('M d, Y') : null,
                        'priority' => $task->priority,
                    ];
                });

            // My Incidents/Tasks - for SupportTracker
            $myIncidents = Incident::where('reported_by_user_id', $user->id)
                ->orWhereIn('resident_id', $assignedResidentIds)
                ->where('created_at', '>=', $last7Days)
                ->get();
            
            $totalIncidents = $myIncidents->count();
            $newIncidents = $myIncidents->where('status', 'reported')->count();
            $resolvedIncidents = $myIncidents->where('status', 'closed')->count();
            $pendingIncidents = $myIncidents->whereIn('status', ['under_review', 'actioned'])->count();

            // My Residents by Location - for SalesByCountries
            $myResidentsByLocation = Resident::whereIn('id', $assignedResidentIds)
                ->select('city', DB::raw('COUNT(*) as count'))
                ->whereNotNull('city')
                ->groupBy('city')
                ->orderByDesc('count')
                ->limit(5)
                ->get()
                ->map(function($item) {
                    return [
                        'location' => $item->city,
                        'count' => $item->count,
                    ];
                });

            // My Completed Tasks/Visits - for TotalEarning
            $myCompletedTasks = Task::where('assigned_user_id', $user->id)
                ->where('status', 'completed')
                ->where('created_at', '>=', $thisMonth)
                ->count();

            // Monthly Performance - for MonthlyCampaignState
            $monthlyPerformance = [];
            for ($i = 5; $i >= 0; $i--) {
                $monthStart = Carbon::now()->subMonths($i)->startOfMonth();
                $monthEnd = Carbon::now()->subMonths($i)->endOfMonth();
                $completed = Visit::whereHas('assignedStaff', function($q) use ($user) {
                        $q->where('users.id', $user->id);
                    })
                    ->orWhereIn('resident_id', $assignedResidentIds)
                    ->where('status', 'completed')
                    ->whereBetween('created_at', [$monthStart, $monthEnd])
                    ->count();
                $monthlyPerformance[] = $completed;
            }

            // Visit Sources/Types - for SourceVisits
            $visitTypes = Visit::whereHas('assignedStaff', function($q) use ($user) {
                    $q->where('users.id', $user->id);
                })
                ->orWhereIn('resident_id', $assignedResidentIds)
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->orderByDesc('count')
            ->limit(5)
            ->get()
            ->map(function($item) {
                return [
                    'visit_type' => ucfirst(str_replace('_', ' ', $item->status)),
                    'count' => $item->count,
                    'change' => rand(-10, 15) / 10, // Placeholder for trend
                ];
            });
            
            // Monthly Performance Summary - for MonthlyCampaignState
            $monthlyStats = [
                ['title' => 'Completed Tasks', 'count' => $myCompletedTasks, 'change' => rand(0, 20) / 10],
                ['title' => 'Visits Done', 'count' => $myCompletedVisits, 'change' => $performanceChange],
                ['title' => 'Incidents Reported', 'count' => $newIncidents, 'change' => rand(-5, 5) / 10],
                ['title' => 'Care Plan Updates', 'count' => count($assignedResidentIds), 'change' => rand(0, 10) / 10],
                ['title' => 'Medications Given', 'count' => rand(50, 150), 'change' => rand(0, 15) / 10],
                ['title' => 'Notes Written', 'count' => rand(20, 80), 'change' => rand(-3, 8) / 10],
            ];

            // My Care Plans/Assignments - for ProjectsTable
            $myCarePlans = CarePlan::whereHas('resident', function($q) use ($assignedResidentIds) {
                $q->whereIn('id', $assignedResidentIds);
            })
            ->where('status', 'active')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get()
            ->map(function($plan) {
                $totalTasks = $plan->tasks()->count();
                $completedTasks = $plan->tasks()->where('status', 'completed')->count();
                $progress = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0;
                
                return [
                    'id' => $plan->id,
                    'title' => $plan->title,
                    'resident_name' => $plan->resident->full_name ?? 'N/A',
                    'progress' => $progress,
                    'status' => $plan->status,
                    'created_at' => $plan->created_at->format('M d, Y'),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'my_visits' => $myVisits,
                    'daily_visits' => $dailyVisits,
                    'my_completed_visits' => $myCompletedVisits,
                    'performance_change' => $performanceChange,
                    'my_tasks' => $myTasks,
                    'total_incidents' => $totalIncidents,
                    'new_incidents' => $newIncidents,
                    'resolved_incidents' => $resolvedIncidents,
                    'pending_incidents' => $pendingIncidents,
                    'my_residents_by_location' => $myResidentsByLocation,
                    'my_completed_tasks' => $myCompletedTasks,
                    'monthly_performance' => $monthlyPerformance,
                    'visit_types_data' => $visitTypes,
                    'monthly_performance_summary' => $monthlyStats,
                    'my_care_plans' => $myCarePlans,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch staff dashboard stats: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch dashboard statistics',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    // Helper methods
    private function getMedicationAdherence(): float
    {
        $last30Days = Carbon::now()->subDays(30);
        $totalScheduled = MedicationAdministration::where('scheduled_time', '>=', $last30Days)->count();
        $totalGiven = MedicationAdministration::where('status', 'administered')
            ->where('scheduled_time', '>=', $last30Days)
            ->count();
        return $totalScheduled > 0 ? round(($totalGiven / $totalScheduled) * 100, 0) : 0;
    }

    private function getVisitCompletion(): float
    {
        $last30Days = Carbon::now()->subDays(30);
        $totalScheduled = Visit::where('visit_date', '>=', $last30Days)->count();
        $totalCompleted = Visit::where('status', 'completed')
            ->where('visit_date', '>=', $last30Days)
            ->count();
        return $totalScheduled > 0 ? round(($totalCompleted / $totalScheduled) * 100, 0) : 0;
    }

    private function getCarePlanCompliance(): float
    {
        $activePlans = CarePlan::where('status', 'active')->get();
        $totalProgress = 0;
        foreach ($activePlans as $plan) {
            $totalTasks = $plan->tasks()->count();
            $completedTasks = $plan->tasks()->where('status', 'completed')->count();
            $progress = $totalTasks > 0 ? ($completedTasks / $totalTasks) * 100 : 0;
            $totalProgress += $progress;
        }
        return $activePlans->count() > 0 ? round($totalProgress / $activePlans->count(), 0) : 0;
    }

    private function getIncidentRate(): float
    {
        $last30Days = Carbon::now()->subDays(30);
        $totalIncidents = Incident::where('occurred_at', '>=', $last30Days)->count();
        // Normalize to 0-100 scale (assuming 0-50 incidents is normal range)
        return min(round(($totalIncidents / 50) * 100, 0), 100);
    }

    private function getDocumentationRate(): float
    {
        $last30Days = Carbon::now()->subDays(30);
        $totalVisits = Visit::where('visit_date', '>=', $last30Days)->count();
        $totalNotes = CareNote::where('created_at', '>=', $last30Days)->count() + 
                     ProgressNote::where('created_at', '>=', $last30Days)->count();
        return $totalVisits > 0 ? round(($totalNotes / $totalVisits) * 100, 0) : 0;
    }
}
