<?php

namespace App\Services;

use App\Enums\StudentStatus;
use App\Models\Student;
use App\Models\Classroom;
use App\Models\ActivityLog;
use App\Models\SchoolProfile;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class StudentPromotionService
{
    protected function recordActivityLogs(array $records): void
    {
        if (empty($records)) {
            return;
        }

        $actorId = Auth::id();
        $now = now();

        $rows = [];
        foreach ($records as $record) {
            /** @var Student $student */
            $student = $record['student'];

            $rows[] = [
                'user_id' => $actorId,
                'action' => $record['type'], // e.g. 'promoted' or 'graduated'
                'entity_type' => Student::class,
                'entity_id' => $student->id,
                'description' => $record['description'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        ActivityLog::insert($rows);
    }

    public function getPromotionPreview(?string $search = null, $majorId = null, $level = null): array
    {
        $schoolProfile = SchoolProfile::first();
        $educationLevel = strtoupper((string) ($schoolProfile?->education_level ?? ''));
        $isSeniorHigh = in_array($educationLevel, ['SMA', 'SMK'], true);
        $maxLevel = $this->getMaxLevelForSchool($educationLevel);

        $classrooms = Classroom::with('major')
            ->where('is_active', true)
            ->orderBy('level')
            ->orderBy('class_number')
            ->get()
            ->keyBy('id');

        $query = Student::query()
            ->with(['classroom.major'])
            ->where('status', 'active')
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('fullname', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%")
                        ->orWhere('nisn', 'like', "%{$search}%");
                });
            })
            ->when($majorId, function ($q) use ($majorId) {
                $q->whereHas('classroom', fn($c) => $c->where('major_id', $majorId));
            })
            ->when($level, function ($q) use ($level) {
                $q->whereHas('classroom', fn($c) => $c->where('level', (int) $level));
            });

        $paginated = (clone $query)
            ->orderBy('fullname')
            ->paginate(5)
            ->withQueryString()
            ->through(function (Student $student) use ($classrooms, $isSeniorHigh, $maxLevel) {
                $currentClassroom = $student->classroom ? clone $student->classroom : null;
                $isFinalGrade = $currentClassroom !== null
                    && $maxLevel !== null
                    && (int) $currentClassroom->level >= $maxLevel;

                $rawTarget = ($currentClassroom && ! $isFinalGrade)
                    ? $this->findTargetClassroom($currentClassroom, $classrooms, $isSeniorHigh)
                    : null;

                $targetClassroom = $rawTarget ? clone $rawTarget : null;

                if ($currentClassroom) {
                    $currentClassroom->setAttribute(
                        'display_name',
                        $this->formatClassroomLabel($currentClassroom, $isSeniorHigh)
                    );
                }

                if ($targetClassroom) {
                    $targetClassroom->setAttribute(
                        'display_name',
                        $this->formatClassroomLabel($targetClassroom, $isSeniorHigh)
                    );
                }

                $isGraduating = $currentClassroom !== null && $isFinalGrade;
                $missingTargetClassroom = $currentClassroom !== null && ! $isFinalGrade && $rawTarget === null;

                return (object) [
                    'student' => $student,
                    'nis' => $student->nis,
                    'classroom' => $currentClassroom,
                    'next_classroom' => $targetClassroom,
                    'is_graduating' => $isGraduating,
                    'missing_target_classroom' => $missingTargetClassroom,
                    'can_promote' => $targetClassroom !== null || $isGraduating,
                ];
            });

        $filteredStudents = (clone $query)->get();
        $graduatingCount = 0;
        $promotableCount = 0;

        foreach ($filteredStudents as $student) {
            $target = $student->classroom
                ? $this->findTargetClassroom($student->classroom, $classrooms, $isSeniorHigh)
                : null;

            if ($student->classroom !== null && $target === null) {
                $graduatingCount++;
            } elseif ($target !== null) {
                $promotableCount++;
            }
        }

        return [
            'students' => $paginated,
            'summary' => [
                'total' => $filteredStudents->count(),
                'to_promote' => $promotableCount,
                'to_graduate' => $graduatingCount,
            ],
        ];
    }

    public function formatClassroomLabel(Classroom $classroom, bool $isSeniorHigh): string
    {
        $level = (int) $classroom->level;
        $number = (int) $classroom->class_number;

        if ($isSeniorHigh) {
            $majorCode = strtoupper((string) ($classroom->major?->code ?? $classroom->major?->name ?? 'GEN'));
            return "{$level}-{$majorCode}-{$number}";
        }

        // SD / SMP: 1 -> A, 2 -> B, 3 -> C...
        $sectionLetter = $this->numberToLetter($number);
        return "{$level}{$sectionLetter}";
    }

    protected function findTargetClassroom(?Classroom $current, $classrooms, bool $isSeniorHigh): ?Classroom
    {
        if (! $current) {
            return null;
        }

        $nextLevel = (int) $current->level + 1;

        return $classrooms->first(function (Classroom $candidate) use ($current, $nextLevel, $isSeniorHigh) {
            if ((int) $candidate->level !== $nextLevel) {
                return false;
            }

            if ($isSeniorHigh) {
                return (int) $candidate->major_id === (int) $current->major_id
                    && (int) $candidate->class_number === (int) $current->class_number;
            }

            return (int) $candidate->class_number === (int) $current->class_number;
        });
    }

    protected function getMaxLevelForSchool(string $educationLevel): ?int
    {
        return match (strtoupper(trim($educationLevel))) {
            'SD' => 6,
            'SMP' => 9,
            'SMA', 'SMK' => 12,
            default => null,
        };
    }

    protected function numberToLetter(int $number): string
    {
        if ($number < 1) {
            return 'A';
        }

        // 1 -> A (ASCII 65)
        return chr(64 + min($number, 26));
    }

    public function promoteStudents(array $studentIds): int
    {
        $cleanIds = collect($studentIds)
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->unique()
            ->values();

        if ($cleanIds->isEmpty()) {
            return 0;
        }

        // Build preview rows for all active students so promotions aren't limited to page 1
        $previewRows = $this->buildPromotionRows()->keyBy(fn($row) => $row->student->id);
        $updatedCount = 0;
        $promotedRecords = [];

        DB::transaction(function () use ($cleanIds, $previewRows, &$updatedCount, &$promotedRecords) {
            foreach ($cleanIds as $id) {
                $row = $previewRows->get($id);

                if (! $row || empty($row->can_promote)) {
                    continue;
                }

                /** @var Student $student */
                $student = $row->student;
                $fromLabel = $row->classroom?->display_name ?? '-';

                if ($row->next_classroom) {
                    $toLabel = $row->next_classroom->display_name;

                    $student->update([
                        'classroom_id' => $row->next_classroom->id,
                    ]);

                    $updatedCount++;
                    $promotedRecords[] = [
                        'type' => 'naik kelas',
                        'student' => $student,
                        'description' => "Naik Kelas {$student->fullname} (NIS: {$student->nis}) dari {$fromLabel} ke {$toLabel}.",
                    ];
                } elseif (! empty($row->is_graduating)) {
                    $student->update([
                        'status' => StudentStatus::GRADUATED,
                        'classroom_id' => null,
                    ]);

                    $updatedCount++;
                    $promotedRecords[] = [
                        'type' => 'lulus',
                        'student' => $student,
                        'description' => "Lulus {$student->fullname} (NIS: {$student->nis}) dari {$fromLabel}.",
                    ];
                }
            }
        });

        $this->recordActivityLogs($promotedRecords);
        return $updatedCount;
    }

    protected function buildPromotionRows(?string $search = null, $majorId = null, $level = null)
    {
        $schoolProfile = SchoolProfile::first();
        $educationLevel = strtoupper(trim((string) ($schoolProfile?->education_level ?? '')));
        $isSeniorHigh = in_array($educationLevel, ['SMA', 'SMK'], true);
        $maxLevel = $this->getMaxLevelForSchool($educationLevel);

        $classrooms = Classroom::with('major')
            ->where('is_active', true)
            ->orderBy('level')
            ->orderBy('class_number')
            ->get()
            ->keyBy('id');

        $students = Student::query()
            ->with(['classroom.major'])
            ->where('status', 'active')
            ->when(! blank($search), function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('fullname', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%")
                        ->orWhere('nisn', 'like', "%{$search}%");
                });
            })
            ->when(! blank($majorId), function ($q) use ($majorId) {
                $q->whereHas('classroom', fn($c) => $c->where('major_id', $majorId));
            })
            ->when(! blank($level), function ($q) use ($level) {
                $q->whereHas('classroom', fn($c) => $c->where('level', (int) $level));
            })
            ->orderBy('fullname')
            ->get();

        return $students->map(function (Student $student) use ($classrooms, $isSeniorHigh, $maxLevel) {
            $currentClassroom = $student->classroom ? clone $student->classroom : null;
            $isFinalGrade = $currentClassroom !== null
                && $maxLevel !== null
                && (int) $currentClassroom->level >= $maxLevel;

            $rawTarget = ($currentClassroom && ! $isFinalGrade)
                ? $this->findTargetClassroom($currentClassroom, $classrooms, $isSeniorHigh)
                : null;

            $targetClassroom = $rawTarget ? clone $rawTarget : null;

            if ($currentClassroom) {
                $currentClassroom->setAttribute(
                    'display_name',
                    $this->formatClassroomLabel($currentClassroom, $isSeniorHigh)
                );
            }

            if ($targetClassroom) {
                $targetClassroom->setAttribute(
                    'display_name',
                    $this->formatClassroomLabel($targetClassroom, $isSeniorHigh)
                );
            }

            $isGraduating = $currentClassroom !== null && $isFinalGrade;
            $missingTargetClassroom = $currentClassroom !== null && ! $isFinalGrade && $rawTarget === null;

            return (object) [
                'student' => $student,
                'nis' => $student->nis,
                'classroom' => $currentClassroom,
                'next_classroom' => $targetClassroom,
                'is_graduating' => $isGraduating,
                'missing_target_classroom' => $missingTargetClassroom,
                'can_promote' => $targetClassroom !== null || $isGraduating,
            ];
        });
    }

    public function getEligibleStudentIds(?string $search = null, $majorId = null, $level = null): array
    {
        return $this->buildPromotionRows($search, $majorId, $level)
            ->filter(fn($row) => ! empty($row->can_promote))
            ->map(fn($row) => (int) $row->student->id)
            ->values()
            ->all();
    }
}
