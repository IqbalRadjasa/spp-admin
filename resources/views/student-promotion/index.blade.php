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
                        <h1 class="text-2xl font-bold text-[#6E3511]">Kenaikan Kelas Siswa</h1>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-3 gap-4">
            <x-widget-summary title="Total Siswa Aktif" value="{{ $summary['total'] }}" icon="ri-group-fill" />

            <x-widget-summary title="Siswa Naik Kelas" value="{{ $summary['to_promote'] }}" icon="ri-award-fill" />

            <x-widget-summary title="Siswa Lulus" value="{{ $summary['to_graduate'] }}" icon="ri-graduation-cap-line" />
        </div>

        <div class="bg-white shadow-sm rounded-xl">
            <div class="p-6">
                <form method="GET" action="{{ url()->current() }}"
                    class="flex flex-col sm:flex-row sm:items-center gap-3 mb-6">
                    <div class="w-full sm:w-72 md:w-80">
                        <x-form.text-input type="text" name="search" :value="request('search')"
                            placeholder="Cari nama siswa atau NIS..." />
                    </div>

                    <x-form.select-input id="level" name="level" class="md:w-40">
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

                <div x-data="promotionSelection({
                    filterKey: @js(
                        md5(
                            json_encode([
                                'search' => request('search'),
                                'major' => request('major'),
                                'level' => request('level'),
                            ]),
                        ),
                    ),
                    pageIds: @js($promotions->getCollection()->filter(fn($p) => empty($p->missing_target_classroom))->map(fn($p) => (string) ($p->student->id ?? $p->id))->values()),
                    })">
                    <form id="promoteStudentProcess" method="POST" action="{{ route('student-promotion.promote') }}"
                        x-data="{
                            submitForm() {
                                confirmAndSubmit('promoteStudentProcess', {
                                    title: 'Lanjutkan Proses Kenaikan / Kelulusan?',
                                    text: 'Proses mungkin akan sedikit lambat jika data siswa banyak.',
                                    confirmButtonText: 'Ya!'
                                });
                            }
                        }" @submit.prevent="submitForm">
                        @csrf

                        <input type="hidden" name="search" value="{{ request('search') }}">
                        <input type="hidden" name="major" value="{{ request('major') }}">
                        <input type="hidden" name="level" value="{{ request('level') }}">
                        <input type="hidden" name="select_all_filtered" :value="selectAllFiltered ? '1' : '0'">

                        {{-- Include IDs selected on OTHER pages when not using selectAllFiltered --}}
                        <template x-if="!selectAllFiltered">
                            <div>
                                <template x-for="id in selectedIds.filter((id) => !pageIds.includes(id))"
                                    :key="id">
                                    <input type="hidden" name="student_ids[]" :value="id">
                                </template>
                            </div>
                        </template>

                        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div class="flex flex-wrap items-center gap-4 text-sm text-stone-600">
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" x-model="selectAllFiltered"
                                        class="rounded border-stone-300 text-stone-800 focus:ring-stone-500" />
                                    <span>
                                        Pilih semua hasil filter
                                        ({{ $summary['to_promote'] + $summary['to_graduate'] }} siswa siap diproses)
                                    </span>
                                </label>

                                <span x-show="!selectAllFiltered" class="text-xs text-stone-500">
                                    (<span x-text="selectedIds.length"></span> siswa dipilih)
                                </span>

                                <button type="button" x-show="selectedIds.length > 0 || selectAllFiltered"
                                    @click="clearSelection()"
                                    class="text-xs underline text-stone-500 hover:text-stone-800">
                                    Reset pilihan
                                </button>
                            </div>

                            <button type="submit" :disabled="!selectAllFiltered && selectedIds.length === 0"
                                class="px-4 py-2 bg-[#91AC67] border border-transparent rounded-md font-semibold text-xs text-white capitalize tracking-widest hover:bg-[#91AC67]/80 focus:bg-[#91AC67]/80 active:bg-[#91AC67]/90 focus:outline-none focus:ring-2 focus:ring-[#91AC67]/60 focus:ring-offset-2 transition ease-in-out duration-150 disabled:opacity-40">
                                Proses Kenaikan / Kelulusan
                            </button>
                        </div>

                        <x-table :headers="['Pilih', 'Nama', 'NIS', 'Kelas Saat Ini', 'Kelas Selanjutnya']" :empty="$promotions->isEmpty()">
                            <x-slot:head>
                                <th class="px-4 py-3 text-left">
                                    <input type="checkbox" :disabled="selectAllFiltered"
                                        @change="togglePageAll($event.target.checked)" :checked="isPageAllSelected()"
                                        class="rounded border-stone-300 text-stone-800 focus:ring-stone-500 disabled:opacity-40" />
                                </th>
                                <th class="px-4 py-3 text-left">Nama</th>
                                <th class="px-4 py-3 text-left">NIS</th>
                                <th class="px-4 py-3 text-left">Kelas Saat Ini</th>
                                <th class="px-4 py-3 text-left">Kelas Selanjutnya</th>
                            </x-slot:head>

                            @foreach ($promotions as $promotion)
                                @php
                                    $student = $promotion->student ?? $promotion;
                                    $currentClassName = data_get($promotion, 'classroom.display_name') ?? '-';
                                    $nextClassName = data_get($promotion, 'next_classroom.display_name') ?? 'N/A';
                                    $isDisabled = !empty($promotion->missing_target_classroom);
                                @endphp

                                <x-table.tr>
                                    <x-table.td>
                                        <input type="checkbox" name="student_ids[]" value="{{ $student->id }}"
                                            x-model="selectedIds" @disabled($isDisabled)
                                            :disabled="selectAllFiltered || {{ $isDisabled ? 'true' : 'false' }}"
                                            class="rounded border-stone-300 text-stone-800 focus:ring-stone-500 disabled:opacity-40" />
                                    </x-table.td>

                                    <x-table.td>{{ $student->fullname }}</x-table.td>
                                    <x-table.td>{{ $promotion->nis ?? $student->nis }}</x-table.td>
                                    <x-table.td>
                                        <x-table.code-pill>{{ $currentClassName }}</x-table.code-pill>
                                    </x-table.td>
                                    <x-table.td>
                                        @if (!empty($promotion->is_graduating))
                                            <x-table.badge variant="cream">Lulus</x-table.badge>
                                        @elseif (!empty($promotion->missing_target_classroom))
                                            <x-table.badge variant="cream">Kelas Tujuan Belum Ada</x-table.badge>
                                        @else
                                            <x-table.badge variant="olive">{{ $nextClassName }}</x-table.badge>
                                        @endif
                                    </x-table.td>
                                </x-table.tr>
                            @endforeach
                        </x-table>
                    </form>
                </div>

                {{ $promotions->links('vendor.pagination.default') }}
            </div>
        </div>
    </div>

    <script>
        function promotionSelection({
            pageIds
        }) {
            const storageKey = 'student_promotion_selection';

            const loadState = () => {
                try {
                    const raw = sessionStorage.getItem(storageKey);
                    if (!raw) return {
                        selectedIds: [],
                        selectAllFiltered: false
                    };
                    const parsed = JSON.parse(raw);
                    return {
                        selectedIds: Array.isArray(parsed.selectedIds) ? parsed.selectedIds.map(String) : [],
                        selectAllFiltered: Boolean(parsed.selectAllFiltered),
                    };
                } catch (e) {
                    return {
                        selectedIds: [],
                        selectAllFiltered: false
                    };
                }
            };

            const initial = loadState();

            return {
                selectedIds: initial.selectedIds,
                selectAllFiltered: initial.selectAllFiltered,
                pageIds: pageIds.map(String),

                init() {
                    this.$watch('selectedIds', () => this.saveState());
                    this.$watch('selectAllFiltered', () => this.saveState());
                },

                saveState() {
                    sessionStorage.setItem(storageKey, JSON.stringify({
                        selectedIds: this.selectedIds,
                        selectAllFiltered: this.selectAllFiltered,
                    }));
                },

                clearSelection() {
                    this.selectedIds = [];
                    this.selectAllFiltered = false;
                    sessionStorage.removeItem(storageKey);
                },

                togglePageAll(checked) {
                    if (checked) {
                        const merged = new Set([...this.selectedIds, ...this.pageIds]);
                        this.selectedIds = Array.from(merged);
                    } else {
                        this.selectedIds = this.selectedIds.filter((id) => !this.pageIds.includes(id));
                    }
                },

                isPageAllSelected() {
                    return this.pageIds.length > 0 && this.pageIds.every((id) => this.selectedIds.includes(id));
                },
            };
        }
    </script>
</x-app-layout>
