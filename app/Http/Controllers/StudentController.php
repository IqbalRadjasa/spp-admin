<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Major;
use App\Models\Student;
use App\Models\Classroom;
use App\Models\Occupation;
use App\Models\Payment;
use App\Models\SchoolProfile;
use App\Models\StudentParent;
use App\Services\ActivityLogService;

use App\Notifications\StudentLinkedNotification;
use App\Services\StudentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;

class StudentController extends Controller
{
    public function __construct(StudentService $studentService)
    {
        $this->studentService = $studentService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $schoolProfile = SchoolProfile::first();
        $enrollmentYears = Student::select('enrollment_year')
            ->whereNotNull('enrollment_year')
            ->distinct()
            ->orderBy('enrollment_year', 'desc')
            ->pluck('enrollment_year');

        $query = Student::select(['id', 'fullname', 'nickname', 'nis', 'classroom_id', 'avatar', 'enrollment_year', 'status'])
            ->with([
                'classroom' => function ($q) {
                    $q->select(['id', 'class_number', 'level', 'major_id']);
                },
                'classroom.major' => function ($q) {
                    $q->select(['id', 'name', 'code']);
                }
            ])
            ->when($request->filled('search'), function ($query) use ($request) {
                $query->where('fullname', 'like', '%' . $request->search . '%')
                    ->orWhere('nis', 'like', '%' . $request->search . '%');
            })
            ->when($request->filled('major'), function ($query) use ($request) {
                $query->whereHas(
                    'classroom.major',
                    function ($q) use ($request) {
                        $q->where(
                            'id',
                            $request->major
                        );
                    }
                );
            })
            ->when($request->filled('level'), function ($query) use ($request) {
                $query->whereHas(
                    'classroom',
                    function ($q) use ($request) {
                        $q->where(
                            'level',
                            $request->level
                        );
                    }
                );
            })
            ->when($request->filled('enrollment_year'), function ($query) use ($request) {
                $query->where('enrollment_year', $request->enrollment_year);
            })
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->where('status', $request->status);
            });

        // SUMMARY
        $totalStudents = (clone $query)
            ->where('status', 'active')
            ->count();
        $majorSummaries = Major::withCount(['students'])->get();


        $students = $query
            ->latest()
            ->paginate(5)
            ->withQueryString();

        // dd($students);

        $majors = Major::all();


        return view(
            'students.index',
            compact(
                'students',
                'majors',
                'enrollmentYears',
                'majorSummaries',
                'totalStudents',
                'schoolProfile'
            )
        );
    }
    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $schoolProfile = SchoolProfile();
        $educationLevel = $schoolProfile?->education_level;
        $majors = Major::select('id', 'name')->where('is_active', true)->orderBy('id', 'asc')->get();
        $classrooms = Classroom::select('id')->get();
        $occupations = Occupation::select('id', 'name')->where('is_active', true)->orderBy('code', 'asc')->get();

        return view('students.create', compact(
            'classrooms',
            'majors',
            'schoolProfile',
            'occupations',
            'educationLevel'
        ));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, ActivityLogService $activityLog)
    {
        $validated = $request->validate([
            'fullname' => 'required|string|max:255',
            'nickname' => 'nullable|string|max:100',
            // 'nis' => [
            //     'required',
            //     'string',
            //     'max:10',
            //     Rule::unique('students', 'nis')->whereNull('deleted_at'), // Handles soft-deletes correctly
            // ],
            'nisn' => [
                'nullable',
                'string',
                'max:10',
                Rule::unique('students', 'nisn')->whereNull('deleted_at'),
            ],
            'gender' => 'required|in:L,P',
            'place_of_birth' => 'required|string|max:100',
            'date_of_birth' => 'required|date',
            'religion' => 'required|string',
            'phone' => 'required|string|max:20',
            'status' => 'required',
            'classroom_id' => 'required|exists:classrooms,id',
            'address' => 'required|string',
            'avatar' => 'required|image|mimes:jpeg,png,jpg,webp|max:2048',
            'parent_id' => 'required|exists:users,id', // Single ID check
        ]);

        DB::beginTransaction();

        try {
            if ($request->hasFile('avatar')) {
                $validated['avatar'] = $request->file('avatar')->store('students/avatars', 'public');
            }

            // 2. Create Student Record
            $student = Student::create([
                'fullname' => $validated['fullname'],
                'nickname' => $validated['nickname'] ?? null,
                'nis' => 'TEMP',
                'nisn' => $validated['nisn'] ?? null,
                'gender' => $validated['gender'],
                'place_of_birth' => $validated['place_of_birth'] ?? null,
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'religion' => $validated['religion'] ?? null,
                'phone' => !empty($validated['phone']) ? normalizePhone($validated['phone']) : null,
                'enrollment_year' => now()->format('Y'),
                'status' => $validated['status'],
                'classroom_id' => $validated['classroom_id'],
                'address' => $validated['address'] ?? null,
                'avatar' => $validated['avatar'] ?? null,
            ]);

            $this->studentService->generateNIS($student);

            if (!empty($validated['parent_id'])) {
                $student->parents()->sync([
                    $validated['parent_id'] => [
                        'relationship' => $validated['relationship'] ?? 'father',
                    ],
                ]);

                $parent = User::find($validated['parent_id']);
                if ($parent) {
                    $parent->notify(new StudentLinkedNotification($student));
                }
            }

            // 4. Log Activity
            $activityLog->log(
                'created',
                'student',
                $student->id,
                'Created Student ' . $student->fullname
            );

            DB::commit();

            return redirect()
                ->route('students.index')
                ->with('success', 'Data siswa berhasil ditambahkan dan orang tua telah diberi notifikasi!');
        } catch (\Exception $e) {
            DB::rollBack();

            if (isset($validated['avatar'])) {
                Storage::disk('public')->delete($validated['avatar']);
            }

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Gagal menambahkan data siswa: ' . $e->getMessage());
        }
    }
    /**
     * Display the specified resource.
     */
    public function show(Student $student)
    {
        $student->load([
            'classroom.major',
            'parents' => function ($query) {
                $query->withPivot('relationship');
            },
            'parents.studentParent.occupation'
        ]);

        $payments = Payment::with([
            'bill' => function ($q) {
                $q->select(['id', 'billing_period', 'status', 'student_id']);
            },
            'bill.student' => function ($q) {
                $q->select(['id', 'fullname', 'nis', 'avatar']);
            },
            'paymentMethod',
        ])
            ->whereHas('bill', function ($q) use ($student) {
                $q->where('student_id', $student->id);
            })
            ->where('status', 'paid')
            ->latest('paid_at')
            ->take(5)
            ->get();
        // dd($payments);

        $parent = $student->parents->first();

        $majors = Major::all();
        $classrooms = Classroom::all();
        $schoolProfile = SchoolProfile::first();

        return view('students.show', compact(
            'student',
            'parent',
            'classrooms',
            'schoolProfile',
            'majors',
            'payments'
        ));
    }
    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Student $student)
    {
        $student->load([
            'parents' => function ($query) {
                $query->withPivot('relationship');
            },
        ]);

        $parentModel = $student->parents->first();

        // Map parent object for TomSelect initialization
        $selectedParent = $parentModel ? [
            'id' => $parentModel->id,
            'fullname' => $parentModel->name ?? $parentModel->fullname,
            'email' => $parentModel->email ?? '-',
            'phone' => $parentModel->studentParent?->phone ?? $parentModel->phone ?? '-',
        ] : null;

        $majors = Major::all();
        $classrooms = Classroom::all();
        $schoolProfile = SchoolProfile();
        $educationLevel = $schoolProfile?->education_level;

        return view('students.edit', compact(
            'student',
            'selectedParent',
            'classrooms',
            'schoolProfile',
            'majors',
            'educationLevel'
        ));
    }
    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Student $student, ActivityLogService $activityLog)
    {
        $validated = $request->validate([
            'fullname' => 'required|string|max:255',
            'nickname' => 'nullable|string|max:100',
            'nisn' => [
                'nullable',
                'string',
                'max:10',
                Rule::unique('students', 'nisn')->whereNull('deleted_at'),
            ],
            'gender' => 'required|in:L,P',
            'place_of_birth' => 'required|string|max:100',
            'date_of_birth' => 'required|date',
            'religion' => 'required|string',
            'phone' => 'required|string|max:20',
            'status' => 'required',
            'classroom_id' => 'required|exists:classrooms,id',
            'address' => 'required|string',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'parent_id' => 'required|exists:users,id', // Single ID check
        ]);

        DB::beginTransaction();

        $newAvatarPath = null;
        $oldAvatarPath = $student->avatar;

        try {
            if ($request->hasFile('avatar')) {
                $newAvatarPath = $request->file('avatar')->store('students/avatars', 'public');
                $validated['avatar'] = $newAvatarPath;
            } else {
                $validated['avatar'] = $student->avatar;
            }

            // 2. Update Student Record
            $student->update([
                'fullname' => $validated['fullname'],
                'nickname' => $validated['nickname'] ?? null,
                'nisn' => $validated['nisn'] ?? null,
                'gender' => $validated['gender'],
                'place_of_birth' => $validated['place_of_birth'] ?? null,
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'religion' => $validated['religion'] ?? null,
                'phone' => !empty($validated['phone']) ? normalizePhone($validated['phone']) : null,
                'enrollment_year' => $validated['enrollment_year'] ?? $student->enrollment_year,
                'status' => $validated['status'],
                'classroom_id' => $validated['classroom_id'],
                'address' => $validated['address'] ?? null,
                'avatar' => $validated['avatar'] ?? $student->avatar,
            ]);

            // Delete previous avatar file from storage if a new one was uploaded successfully
            if ($newAvatarPath && $oldAvatarPath && Storage::disk('public')->exists($oldAvatarPath)) {
                Storage::disk('public')->delete($oldAvatarPath);
            }

            // 3. Update Parent Pivot Table Relation
            if (!empty($validated['parent_id'])) {
                $currentParentId = $student->parents->first()?->id;

                $student->parents()->sync([
                    $validated['parent_id'] => [
                        'relationship' => $validated['relationship'] ?? 'father',
                    ],
                ]);

                // Optional: Send notification if parent changed
                if ($currentParentId !== (int) $validated['parent_id']) {
                    $parent = User::find($validated['parent_id']);
                    if ($parent) {
                        $parent->notify(new StudentLinkedNotification($student));
                    }
                }
            } else {
                // Detach parent relationship if parent_id is cleared
                $student->parents()->detach();
            }

            // 4. Log Activity
            $activityLog->log(
                'updated',
                'student',
                $student->id,
                'Updated Student ' . $student->fullname
            );

            DB::commit();

            return redirect()
                ->route('students.index')
                ->with('success', 'Data siswa berhasil diperbarui!');
        } catch (\Exception $e) {
            DB::rollBack();

            // Remove newly uploaded avatar if transaction failed
            if ($newAvatarPath && Storage::disk('public')->exists($newAvatarPath)) {
                Storage::disk('public')->delete($newAvatarPath);
            }

            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui data siswa: ' . $e->getMessage());
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Student $student, ActivityLogService $activityLog): RedirectResponse
    {
        DB::transaction(function () use ($student, $activityLog) {
            $timestamp = time();
            $studentName = $student->fullname;
            $avatarPath = $student->avatar;

            // 1. Append timestamp suffix to unique columns to free up NIS/NISN
            $student->update([
                'nis' => $student->nis . '_deleted_' . $timestamp,
                'nisn' => $student->nisn ? $student->nisn . '_deleted_' . $timestamp : null,
            ]);

            // 2. Detach parent relationship from pivot table
            $student->parents()->detach();

            // 3. Delete avatar file from storage if present
            if ($avatarPath && Storage::disk('public')->exists($avatarPath)) {
                Storage::disk('public')->delete($avatarPath);
                $student->update(['avatar' => null]);
            }

            // 4. Soft delete (or force delete) student record
            $student->delete();

            // 5. Log activity
            $activityLog->log(
                'deleted',
                'student',
                $student->id,
                "Deleted Student {$studentName}"
            );
        });

        return redirect()
            ->route('students.index')
            ->with('success', "Data siswa {$student->fullname} berhasil dihapus.");
    }

    public function searchParent(Request $request)
    {
        $query = $request->input('q');

        if (blank($query)) {
            return response()->json([]);
        }

        $parents = StudentParent::query()
            ->with('user:id,email')
            ->where('fullname', 'LIKE', "%{$query}%")
            ->orWhere('phone', 'LIKE', "%{$query}%")
            ->orWhereHas('user', function ($q) use ($query) {
                $q->where('email', 'LIKE', "%{$query}%");
            })
            ->select('id', 'user_id', 'fullname', 'phone')
            ->limit(10)
            ->get()
            ->map(function ($parent) {
                return [
                    'id' => $parent->user_id,
                    'fullname' => $parent->fullname,
                    'phone' => $parent->phone,
                    'email' => $parent->user?->email ?? '-',
                ];
            });

        return response()->json($parents);
    }
}
