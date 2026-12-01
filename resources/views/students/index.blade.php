@use('App\Enums\StudentStatus')

<x-app-layout>
    <div class="py-6 space-y-6">
        <div
            class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-[#FCECD8] via-[#FCECD8]/70 to-white p-6 border border-[#91AC67]/20 shadow-sm">
            <div class="relative z-10 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div class="flex items-center gap-4">
                    <div
                        class="w-12 h-12 text-xl rounded-xl bg-[#597928] text-[#FCECD8] flex items-center justify-center shadow-md shadow-[#597928]/20">
                        <i class="ri-graduation-cap-line"></i>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-[#6E3511]">Daftar Siswa</h1>
                    </div>
                </div>

                <x-link-button.primary-link :href="route('students.create')" icon="ri-add-line" class="">
                    Tambah Siswa
                </x-link-button.primary-link>
            </div>
        </div>

        <div x-data="{ open: false }" class="mb-6">
            {{-- Grid Wrapper --}}
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                {{-- Always Visible: Grand Total --}}
                <x-widget-summary class="md:col-span-2 lg:col-span-2" title="Total Siswa Aktif"
                    value="{{ $totalStudents }}" icon="ri-group-fill" />

                {{-- Always Visible: First 2 Majors --}}
                @foreach ($majorSummaries->take(2) as $summary)
                    <x-widget-summary title="{{ $summary->name }}" value="{{ $summary->students_count }}" />
                @endforeach

                {{-- Collapsible Container: Remaining Majors --}}
                @if ($majorSummaries->count() > 2)
                    <template x-if="true">
                        <div x-show="open" x-collapse x-cloak class="contents">
                            @foreach ($majorSummaries->skip(2) as $summary)
                                <x-widget-summary title="{{ $summary->name }}" value="{{ $summary->students_count }}" />
                            @endforeach
                        </div>
                    </template>
                @endif
            </div>

            {{-- Toggle Button (Only shows if more than 2 majors exist) --}}
            @if ($majorSummaries->count() > 2)
                <div class="mt-3 flex justify-center">
                    <button @click="open = !open" type="button"
                        class="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold text-[#597928] bg-[#FCECD8]/60 hover:bg-[#FCECD8] border border-[#91AC67]/30 rounded-full transition-all duration-200 shadow-2xs">
                        <span
                            x-text="open ? 'Show Less Majors' : 'Show All Majors ({{ $majorSummaries->count() - 2 }} More)'"></span>
                        <i class="ri-arrow-down-s-line text-sm transition-transform duration-200"
                            :class="{ 'rotate-180': open }"></i>
                    </button>
                </div>
            @endif
        </div>

        <div class="bg-white shadow-sm rounded-xl">
            <div class="p-6">
                <form method="GET" action="{{ url()->current() }}"
                    class="flex flex-col sm:flex-row sm:items-center gap-3 mb-6">
                    <div class="w-full sm:w-72 md:w-80">
                        <x-form.text-input type="text" name="search" :value="request('search')"
                            placeholder="Cari nama siswa atau NIS..." class="w-full" />
                    </div>

                    <x-form.select-input name="enrollment_year" class="md:w-32" id="enrollment-year-filter">
                        <option value="">Semua Angkatan / Tahun</option>
                        @foreach ($enrollmentYears as $year)
                            <option value="{{ $year }}" @selected(request('enrollment_year') == $year)>
                                {{ $year }}
                            </option>
                        @endforeach
                    </x-form.select-input>

                    <x-form.select-input id="level" name="level" class="md:w-32">
                        <option value="">Semua Tingkat</option>
                        @foreach (classroomLevels() as $level)
                            <option value="{{ $level }}" @selected(request('level') == $level)>
                                Tingkat {{ $level }}
                            </option>
                        @endforeach
                    </x-form.select-input>

                    @if (in_array($schoolProfile->education_level, ['SMA', 'SMK']))
                        <x-form.select-input id="major_id" name="major_id" class="md:w-auto">
                            <option value="">Semua Jurusan</option>
                            @foreach ($majors as $major)
                                <option value="{{ $major->id }}" @selected(request('major_id') == $major->id)>
                                    {{ $major->name }} ({{ $major->code }})
                                </option>
                            @endforeach
                        </x-form.select-input>
                    @endif

                    <x-form.select-input id="status" name="status" class="md:w-40">
                        <option value="">Semua Status</option>
                        @foreach (StudentStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected(request('status') == $status->value)>
                                {{ $status->label() }}
                            </option>
                        @endforeach
                    </x-form.select-input>

                    <div class="flex items-center gap-2">
                        <x-button.primary-button type="submit" class="w-full sm:w-auto justify-center">
                            <i class="ri-filter-3-line mr-1"></i> Filter
                        </x-button.primary-button>

                        @if (request()->hasAny(['search', 'major']))
                            <x-link-button.secondary-link :href="url()->current()">
                                <i class="ri-refresh-line"></i> Reset
                            </x-link-button.secondary-link>
                        @endif
                    </div>
                </form>

                <x-table :headers="['Nama', 'NIS', 'Kelas', 'Tahun Pendaftaran', 'Status', 'Aksi']" :empty="$students->isEmpty()">
                    @foreach ($students as $student)
                        <x-table.tr>
                            <x-table.td>
                                <x-table.avatar-cell :avatar="$student->avatar" :initials="$student->initials" :name="$student->fullname"
                                    :subtitle="$student->nickname" />
                            </x-table.td>

                            <x-table.td>
                                <x-table.code-pill>{{ $student->nis }}</x-table.code-pill>
                            </x-table.td>

                            <x-table.td>
                                <x-table.badge variant="olive">
                                    {{ $student->classroom?->display_name ?? 'N/A' }}
                                </x-table.badge>
                            </x-table.td>

                            <x-table.td>
                                {{ $student->enrollment_year }}
                            </x-table.td>

                            <x-table.td>
                                @if (optional($student->status)->value === 'active')
                                    <x-table.badge variant="olive" class="capitalize">
                                        {{ $student->status->value ?? $student->status }}
                                    </x-table.badge>
                                @elseif (optional($student->status)->value === 'inactive')
                                    <x-table.badge variant="danger" class="capitalize">
                                        {{ $student->status->value ?? $student->status }}
                                    </x-table.badge>
                                @elseif (optional($student->status)->value === 'graduated')
                                    <x-table.badge variant="cream" class="capitalize">
                                        {{ $student->status->value ?? $student->status }}
                                    </x-table.badge>
                                @else
                                    <x-table.badge variant="gray" class="capitalize">
                                        {{ $student->status->value ?? $student->status }}
                                    </x-table.badge>
                                @endif
                            </x-table.td>

                            <x-table.td>
                                <x-dropdown.dropdown align="right" width="48">
                                    <x-slot name="trigger">
                                        <button type="button"
                                            class="flex h-8 w-8 items-center justify-center rounded-lg text-stone-500 hover:bg-stone-100 hover:text-stone-800 transition-colors">
                                            <i class="ri-more-2-fill text-lg"></i>
                                        </button>
                                    </x-slot>

                                    <x-slot name="content">
                                        <x-dropdown.dropdown-link href="{{ route('students.show', $student->id) }}">
                                            Detail
                                        </x-dropdown.dropdown-link>

                                        <x-dropdown.dropdown-link href="{{ route('students.edit', $student->id) }}">
                                            Edit
                                        </x-dropdown.dropdown-link>

                                        <form action="{{ route('students.destroy', $student->id) }}" method="POST"
                                            onsubmit="
                                                event.preventDefault();
                                                confirmAction(() => this.submit(), {
                                                    text: 'This student will be deleted.',
                                                    confirmButtonText: 'Delete',
                                                    confirmButtonColor: '#C0524E'
                                                });">
                                            @csrf
                                            @method('DELETE')
                                            <x-dropdown.dropdown-button type="submit">
                                                Delete
                                            </x-dropdown.dropdown-button>
                                        </form>
                                    </x-slot>
                                </x-dropdown.dropdown>
                            </x-table.td>
                        </x-table.tr>
                    @endforeach
                </x-table>
                {{ $students->links('vendor.pagination.default') }}
            </div>
        </div>
    </div>
    <script>
        window.selectedClassroom = "{{ request('classroom') }}";
        window.selectedMajor = "";
    </script>
</x-app-layout>
