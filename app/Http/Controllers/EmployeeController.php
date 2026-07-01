<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Models\User;
use App\Models\ComplaintStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Requests\StoreComplaintNoteRequest;
use App\Http\Requests\ChangeComplaintStatusRequest;
use App\Services\ComplaintService;

class EmployeeController extends Controller
{
    private ComplaintService $statusService;

    public function __construct(ComplaintService $statusService)
    {
        $this->statusService = $statusService;
    }

    // ==============================
    // 1. شكاوى حسب قطاع الموظف
    // ==============================
    public function showComplaintsByEmployeeSector()
    {
        try {
            $employee = Auth::user();

            if (!$employee || !$employee->sector_id) {
                return response()->json([
                    'status' => false,
                    'message' => 'الموظف غير مرتبط بأي قطاع.'
                ], 400);
            }

            $complaints = Complaint::where('sector_id', $employee->sector_id)
                ->with([
                    'histories' => function ($query) {
                        $query->orderBy('changed_at', 'asc');
                    },
                    'histories.handledBy'
                ])
                ->get();

            $data = $complaints->map(function ($complaint) {
                return [
                    'reference_number' => $complaint->reference_number,
                    'status'           => $complaint->status,
                        
                    
                ];
            });

            return response()->json([
                'status' => true,
                'message' => 'تم جلب الشكاوى حسب القطاع',
                'complaints' => $data
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    // ==============================
    // 2. عرض شكوى واحدة
    // ==============================
    public function showComplaint(Request $request)
    {
        $request->validate([
            'reference_number' => 'required|string|exists:complaints,reference_number',
        ]);

        try {
            $complaint = Complaint::where('reference_number', $request->reference_number)
                ->with([
                    'histories' => function ($query) {
                        $query->orderBy('changed_at', 'asc');
                    },
                    'histories.handledBy'
                ])
                ->first();

            $histories = $complaint->histories->map(function ($history) {
                return [
                    'status' => $history->status,
                    'note'   => $history->note,
                    'changed_at' => $history->changed_at,
                    'handled_by' => [
                        'id' => $history->handled_by,
                        'employee' => $history->handledBy->name ?? 'غير معروف',
                    ],
                ];
            });

            return response()->json([
                'status' => true,
                'complaint' => [
                    'reference_number' => $complaint->reference_number,
                    'status' => $complaint->status,
                    'description' => $complaint->description,
                    'location' => $complaint->location,
                    'histories' => $histories,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    // ==============================
    // 3. كل الشكاوى (Pagination)
    // ==============================
    public function complaints()
    {
        return response()->json([
            'status' => true,
            'complaints' => Complaint::paginate(20)
        ]);
    }

    // ==============================
    // 4. تحديث الحالة
    // ==============================
    public function updateStatus(Request $request, $reference)
    {
        $request->validate([
            'status' => 'required|in:new,processing,resolved,rejected',
            'note'   => 'nullable|string',
        ]);

        $complaint = Complaint::where('reference_number', $reference)->firstOrFail();

        $this->authorize('employeeEdit', $complaint);

        $complaint->update([
            'status' => $request->status
        ]);

        ComplaintStatusHistory::create([
            'complaint_id' => $complaint->complaint_id,
            'handled_by'   => Auth::id(),
            'status'       => $request->status,
            'note'         => $request->note,
            'changed_at'   => now(),
        ]);

        return response()->json([
            'message' => 'Complaint updated successfully'
        ]);
    }

    // ==============================
    // 5. إضافة ملاحظة
    // ==============================
    public function EmployeeAddNote(StoreComplaintNoteRequest $request)
    {
        $employee = Auth::user();

        $complaint = Complaint::where('reference_number', $request->reference_number)
            ->firstOrFail();

        $history = ComplaintStatusHistory::create([
            'complaint_id' => $complaint->complaint_id,
            'handled_by'   => $employee->id,
            'note'         => $request->note,
            'changed_at'   => now(),
        ]);

        return response()->json([
            'message' => 'Note added successfully',
            'handled_by' => $employee->name,
            'data' => $history
        ], 201);
    }

    // ==============================
    // 6. roles
    // ==============================
    public function getRole()
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'message' => 'User not authenticated'
            ], 401);
        }

        return response()->json([
            'roles' => $user->getRoleNames()
        ]);
    }

    // ==============================
    // 7. تغيير الحالة عبر Service
    // ==============================
    public function changeStatus(ChangeComplaintStatusRequest $request)
    {
        try {
            $complaint = $this->statusService->changeStatus(
                $request->validated()
            );

            return response()->json([
                'status' => true,
                'message' => 'Status changed successfully',
                'complaint' => $complaint
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }
}