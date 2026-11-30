<?php

namespace App\Services;

use App\Models\Classroom;
use App\Models\SchoolProfile;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

class StudentPromotionService
{
    public function getPromotionPreview(?string $search = null, $majorId = null, $level = null): array
    {
        $schoolProfile = SchoolProfile::first();
        $educationLevel = strtoupper((string) ($schoolProfile?->education_level ?? ''));
        $isSeniorHigh = in_array($educationLevel, ['SMA', 'SMK'], true);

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
            ->paginate(10)
            ->withQueryString()
            ->through(function (Student $student) use ($classrooms, $isSeniorHigh) {
                $currentClassroom = $student->classroom ? clone $student->classroom : null;
                $rawTarget = $student->classroom
                    ? $this->findTargetClassroom($student->classroom, $classrooms, $isSeniorHigh)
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

                return (object) [
                    'student' => $student,
                    'nis' => $student->nis,
                    'classroom' => $currentClassroom,
                    'next_classroom' => $targetClassroom,
                    'is_graduating' => $student->classroom !== null && $rawTarget === null,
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
        $preview = $this->getPromotionPreview()['students']->keyBy(fn($row) => $row['student']->id);
        $updatedCount = 0;

        DB::transaction(function () use ($studentIds, $preview, &$updatedCount) {
            foreach ($studentIds as $id) {
                $row = $preview->get((int) $id);
                if (! $row) {
                    continue;
                }

                /** @var Student $student */
                $student = $row['student'];

                if ($row['target_classroom']) {
                    $student->update([
                        'classroom_id' => $row['target_classroom']->id,
                    ]);
                    $updatedCount++;
                } elseif ($row['will_graduate']) {
                    $student->update([
                        'status' => 'graduated',
                        'classroom_id' => null,
                    ]);
                    $updatedCount++;
                }
            }
        });

        return $updatedCount;
    }
}
