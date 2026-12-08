@php
    $modalTemperamentTags = collect($allTemperamentTags ?? [])
        ->reject(fn($tag) => strcasecmp(trim($tag->name), 'Under Behavioral Observation') === 0)
        ->values();
@endphp

{{-- Adoption Readiness & Launch Modal Component (Medical Logs as Single Source of Truth) --}}
<div x-data="readinessModalHandler()"
     x-cloak
     x-show="isOpen"
     @open-readiness-modal.window="openModal($event.detail)"
     @keydown.escape.window="closeModal()"
     class="fixed inset-0 z-50 overflow-y-auto"
     aria-labelledby="readiness-modal-title"
     role="dialog"
     aria-modal="true">

    {{-- Backdrop --}}
    <div x-show="isOpen"
         x-transition:enter="ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="closeModal()"
         class="fixed inset-0 bg-slate-900/60 dark:bg-black/80 backdrop-blur-xs transition-opacity"></div>

    {{-- Modal Dialog Panel --}}
    <div class="flex min-h-full items-center justify-center p-2 sm:p-4 text-center">
        <div x-show="isOpen"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             @click.stop
             class="relative transform rounded-2xl sm:rounded-3xl bg-white dark:bg-[#12141C] text-left shadow-2xl transition-all w-full max-w-2xl border border-slate-200/90 dark:border-white/[0.08] max-h-[90vh] sm:max-h-[88vh] flex flex-col overflow-hidden my-auto">

            {{-- Form Header --}}
            <div class="p-4 sm:p-5 border-b border-slate-100 dark:border-white/[0.06] flex items-start justify-between gap-4 bg-slate-50/50 dark:bg-white/[0.02] shrink-0">
                <div class="flex items-center gap-3.5">
                    <div class="w-11 h-11 rounded-2xl bg-[#199CA4]/10 dark:bg-[#199CA4]/20 text-[#199CA4] dark:text-[#41C1CB] flex items-center justify-center shrink-0 border border-[#199CA4]/20 shadow-2xs">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-white" id="readiness-modal-title">
                            Adoption Readiness & Clearance
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            Verify clinical clearance from Medical Logs and assign temperament tags for <strong class="text-slate-700 dark:text-slate-200" x-text="petName"></strong>.
                        </p>
                    </div>
                </div>

                <button type="button"
                        @click="closeModal()"
                        class="p-2 rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/[0.06] transition cursor-pointer"
                        title="Close">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{-- Form Body --}}
            <form :action="actionUrl" method="POST" @submit.prevent="if (isFormValid && !isSubmitting) { isSubmitting = true; $el.submit(); }" class="flex flex-col flex-1 min-h-0 overflow-hidden">
                @csrf

                {{-- Hidden Inputs for Selected Temperament Tag IDs --}}
                <template x-for="tagId in selectedTags" :key="tagId">
                    <input type="hidden" name="temperament_tags[]" :value="tagId">
                </template>

                <div class="p-4 sm:p-5 space-y-4 flex-1 min-h-0 overflow-y-auto overscroll-contain">

                    {{-- Section 1: Clinical & Health Clearance Check (Read-Only Gate + Medical Logs Link) --}}
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-800 dark:text-white flex items-center gap-1.5">
                                <span>1. Clinical Clearance Check</span>
                                <span class="text-rose-500 font-bold">*</span>
                            </h4>
                            <span class="text-[11px] font-bold"
                                  :class="(hasVaccine && hasDeworming) ? 'text-[#199CA4] dark:text-[#41C1CB]' : 'text-amber-600 dark:text-amber-400'">
                                <span x-show="hasVaccine && hasDeworming">Clearance Verified</span>
                                <span x-show="!hasVaccine || !hasDeworming">Requires Medical Logs</span>
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

                            {{-- Core Vaccination Card --}}
                            <div class="p-4 rounded-2xl border transition-all flex flex-col justify-between gap-3"
                                 :class="hasVaccine
                                     ? (vaccineOverdue ? 'bg-amber-50/50 dark:bg-amber-950/20 border-amber-300/80 dark:border-amber-800/50' : 'bg-emerald-50/50 dark:bg-emerald-950/20 border-emerald-200/80 dark:border-emerald-800/40')
                                     : 'bg-slate-50/60 dark:bg-white/[0.02] border-slate-200/80 dark:border-white/[0.08]'">
                                <div>
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[10px] uppercase font-extrabold tracking-wider text-slate-400 block">
                                            Core Vaccination <span class="text-rose-500 font-bold">*</span>
                                        </span>
                                        <span x-show="!hasVaccine" class="text-[10px] font-semibold text-amber-600 dark:text-amber-400 uppercase tracking-wide">Missing</span>
                                        <span x-show="hasVaccine && vaccineOverdue" class="text-[10px] font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wide">Overdue</span>
                                    </div>

                                    <div class="mt-1.5">
                                        <template x-if="hasVaccine">
                                            <div class="space-y-1">
                                                <div class="flex items-center gap-1.5 text-xs font-bold text-emerald-700 dark:text-emerald-300">
                                                    <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                                    <span x-text="vaccineName || 'Core Vaccine'"></span>
                                                </div>
                                                <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium pl-5">
                                                    <span x-show="vaccineDate" x-text="'Given ' + vaccineDate"></span>
                                                    <span x-show="vaccineDate && vaccineNextDue"> &bull; </span>
                                                    <span x-show="vaccineNextDue"
                                                          :class="vaccineOverdue ? 'text-rose-600 dark:text-rose-400 font-bold' : ''"
                                                          x-text="'Due ' + vaccineNextDue"></span>
                                                </p>
                                            </div>
                                        </template>
                                        <template x-if="!hasVaccine">
                                            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                                No vaccination recorded yet
                                            </p>
                                        </template>
                                    </div>
                                </div>

                                <div class="pt-2 border-t border-slate-200/70 dark:border-white/[0.06]">
                                    <a :href="medicalLogUrl('vaccination')"
                                       class="inline-flex items-center justify-center gap-1.5 w-full px-3 py-1.5 rounded-xl text-xs font-bold transition"
                                       :class="hasVaccine
                                           ? 'bg-white dark:bg-[#171923] border border-slate-200 dark:border-white/[0.08] text-slate-700 dark:text-slate-200 hover:border-[#199CA4] hover:text-[#199CA4] dark:hover:text-[#41C1CB]'
                                           : 'bg-[#199CA4] hover:bg-[#13787F] text-white shadow-2xs'">
                                        <span x-text="hasVaccine ? 'Update in Medical Logs' : 'Log Vaccination in Medical Logs'"></span>
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                                    </a>
                                </div>
                            </div>

                            {{-- Deworming Card --}}
                            <div class="p-4 rounded-2xl border transition-all flex flex-col justify-between gap-3"
                                 :class="hasDeworming
                                     ? (dewormingOverdue ? 'bg-amber-50/50 dark:bg-amber-950/20 border-amber-300/80 dark:border-amber-800/50' : 'bg-purple-50/50 dark:bg-purple-950/20 border-purple-200/80 dark:border-purple-800/40')
                                     : 'bg-slate-50/60 dark:bg-white/[0.02] border-slate-200/80 dark:border-white/[0.08]'">
                                <div>
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[10px] uppercase font-extrabold tracking-wider text-slate-400 block">
                                            Deworming <span class="text-rose-500 font-bold">*</span>
                                        </span>
                                        <span x-show="!hasDeworming" class="text-[10px] font-semibold text-amber-600 dark:text-amber-400 uppercase tracking-wide">Missing</span>
                                        <span x-show="hasDeworming && dewormingOverdue" class="text-[10px] font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wide">Overdue</span>
                                    </div>

                                    <div class="mt-1.5">
                                        <template x-if="hasDeworming">
                                            <div class="space-y-1">
                                                <div class="flex items-center gap-1.5 text-xs font-bold text-purple-700 dark:text-purple-300">
                                                    <svg class="w-4 h-4 text-purple-600 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                                    <span x-text="dewormingName || 'Deworming'"></span>
                                                </div>
                                                <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium pl-5">
                                                    <span x-show="dewormingDate" x-text="'Given ' + dewormingDate"></span>
                                                    <span x-show="dewormingDate && dewormingNextDue"> &bull; </span>
                                                    <span x-show="dewormingNextDue"
                                                          :class="dewormingOverdue ? 'text-rose-600 dark:text-rose-400 font-bold' : ''"
                                                          x-text="'Due ' + dewormingNextDue"></span>
                                                </p>
                                            </div>
                                        </template>
                                        <template x-if="!hasDeworming">
                                            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                                No deworming recorded yet
                                            </p>
                                        </template>
                                    </div>
                                </div>

                                <div class="pt-2 border-t border-slate-200/70 dark:border-white/[0.06]">
                                    <a :href="medicalLogUrl('deworming')"
                                       class="inline-flex items-center justify-center gap-1.5 w-full px-3 py-1.5 rounded-xl text-xs font-bold transition"
                                       :class="hasDeworming
                                           ? 'bg-white dark:bg-[#171923] border border-slate-200 dark:border-white/[0.08] text-slate-700 dark:text-slate-200 hover:border-[#4F46E5] hover:text-[#4F46E5] dark:hover:text-[#818CF8]'
                                           : 'bg-[#4F46E5] hover:bg-[#4338CA] text-white shadow-2xs'">
                                        <span x-text="hasDeworming ? 'Update in Medical Logs' : 'Log Deworming in Medical Logs'"></span>
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                                    </a>
                                </div>
                            </div>

                        </div>
                    </div>

                    {{-- Section 2: Behavioral Assessment & Temperament Tags --}}
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-800 dark:text-white flex items-center gap-1.5">
                                <span>2. Behavioral Assessment</span>
                                <span class="text-rose-500 font-bold">*</span>
                            </h4>
                            <span class="text-[11px] font-bold"
                                  :class="isTemperamentClear ? 'text-[#199CA4] dark:text-[#41C1CB]' : 'text-slate-400 dark:text-slate-500'">
                                <span x-show="!isTemperamentClear">Select at least 1</span>
                                <span x-show="isTemperamentClear"><span x-text="selectedTags.length"></span> tag(s) selected</span>
                            </span>
                        </div>

                        {{-- Clickable Tag Cards with Behavioral Descriptions --}}
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-1">
                            <template x-for="tag in allTags" :key="tag.id">
                                <button type="button"
                                        @click="toggleTag(tag.id)"
                                        class="p-2.5 rounded-xl text-left transition-all border cursor-pointer flex flex-col justify-between"
                                        :class="selectedTags.includes(tag.id)
                                            ? 'bg-[#199CA4]/10 dark:bg-[#199CA4]/15 border-[#199CA4] text-slate-900 dark:text-white shadow-2xs'
                                            : 'bg-white dark:bg-[#171923] text-slate-700 dark:text-slate-300 border-slate-200 dark:border-white/[0.08] hover:bg-slate-50 dark:hover:bg-white/[0.04]'">
                                    <div class="flex items-center justify-between gap-1 w-full">
                                        <span class="font-extrabold text-xs" :class="selectedTags.includes(tag.id) ? 'text-[#199CA4] dark:text-[#41C1CB]' : ''" x-text="tag.name"></span>
                                        <span class="w-4 h-4 rounded-full flex items-center justify-center shrink-0 transition-colors"
                                              :class="selectedTags.includes(tag.id) ? 'bg-[#199CA4] text-white' : 'border border-slate-300 dark:border-slate-600'">
                                            <template x-if="selectedTags.includes(tag.id)">
                                                <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                            </template>
                                        </span>
                                    </div>
                                    <span class="text-[10px] text-slate-400 dark:text-slate-500 mt-1.5 leading-tight line-clamp-2" x-text="getTagDescription(tag.name)"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                </div>

                {{-- Modal Footer Actions --}}
                <div class="p-3.5 sm:p-4 border-t border-slate-100 dark:border-white/[0.06] bg-slate-50/50 dark:bg-white/[0.02] flex items-center justify-between gap-2 shrink-0">
                    <div>
                        <template x-if="isFormValid">
                            <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 flex items-center gap-1.5">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                All readiness requirements satisfied
                            </span>
                        </template>
                        <template x-if="!isFormValid">
                            <span class="text-xs font-medium text-slate-400 dark:text-slate-500 flex items-center gap-1.5">
                                <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <span x-text="missingRequirements[0] || 'Complete all requirements above'"></span>
                            </span>
                        </template>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button"
                                @click="closeModal()"
                                class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/[0.08] bg-white dark:bg-[#171923] text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-[#1D1F2C] text-xs font-bold transition cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit"
                                :disabled="isSubmitting || !isFormValid"
                                :class="(!isFormValid || isSubmitting) ? 'opacity-50 cursor-not-allowed bg-slate-400 dark:bg-slate-600 text-slate-200 shadow-none' : 'bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer shadow-sm'"
                                :title="!isFormValid ? 'Please complete all requirements above' : 'Confirm readiness'"
                                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-extrabold transition-all">
                            <template x-if="isSubmitting">
                                <span class="inline-block animate-spin mr-1">
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                    </svg>
                                </span>
                            </template>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                            <span x-text="isSubmitting ? 'Confirming...' : 'Confirm'"></span>
                        </button>
                    </div>
                </div>
            </form>

        </div>
    </div>
</div>

<script>
    function readinessModalHandler() {
        return {
            isOpen: false,
            isSubmitting: false,
            petId: null,
            petName: '',
            petType: 'dog',
            actionUrl: '',
            hasVaccine: false,
            vaccineName: '',
            vaccineDate: '',
            vaccineNextDue: '',
            vaccineOverdue: false,
            hasDeworming: false,
            dewormingName: '',
            dewormingDate: '',
            dewormingNextDue: '',
            dewormingOverdue: false,
            selectedTags: [],
            allTags: @json($modalTemperamentTags),

            medicalLogUrl(category) {
                const base = '{{ route('medical-logs.create') }}';
                const returnTo = encodeURIComponent('{{ route('pets.index', ['status' => 'in_shelter'], false) }}');
                const targetCategory = (!this.hasVaccine && !this.hasDeworming) ? 'both' : category;
                return base + '?pet_id=' + encodeURIComponent(this.petId || '') + '&category=' + encodeURIComponent(targetCategory) + '&redirect_to=' + returnTo;
            },

            getTagDescription(name) {
                const map = {
                    'Affectionate': 'Leans in for pets, purrs, cuddles',
                    'Friendly': 'Greets strangers with soft posture',
                    'Calm': 'Low arousal, rests quietly on bed',
                    'Playful': 'High toy drive, fetch & chase',
                    'Energetic': 'Constantly active, needs exercise',
                    'Independent': 'Self-sufficient, content on own',
                    'Shy': 'Timid initially, warms up slowly',
                    'Alert / Watchdog': 'Vigilant, vocal watchdog at door',
                    'Protective': 'Vigilant, vocal watchdog at door'
                };
                return map[name] || 'Observable behavioral trait';
            },

            get isTemperamentClear() {
                return this.selectedTags && this.selectedTags.length >= 1;
            },

            get isFormValid() {
                return this.isTemperamentClear && this.hasVaccine && this.hasDeworming;
            },

            get missingRequirements() {
                const missing = [];
                if (!this.hasVaccine) {
                    missing.push('Log core vaccination in Medical Logs first');
                }
                if (!this.hasDeworming) {
                    missing.push('Log deworming clearance in Medical Logs first');
                }
                if (!this.isTemperamentClear) {
                    missing.push('Select at least 1 verified temperament tag');
                }
                return missing;
            },

            openModal(detail) {
                this.petId = detail.id;
                this.petName = detail.name || ('Pet no. ' + detail.id);
                this.petType = detail.type || 'dog';
                this.actionUrl = detail.action;
                this.hasVaccine = !!detail.hasVaccine;
                this.vaccineName = detail.vaccineName || '';
                this.vaccineDate = detail.vaccineDate || '';
                this.vaccineNextDue = detail.vaccineNextDue || '';
                this.vaccineOverdue = !!detail.vaccineOverdue;
                this.hasDeworming = !!detail.hasDeworming;
                this.dewormingName = detail.dewormingName || '';
                this.dewormingDate = detail.dewormingDate || '';
                this.dewormingNextDue = detail.dewormingNextDue || '';
                this.dewormingOverdue = !!detail.dewormingOverdue;

                const allowedTagIds = this.allTags.map(t => Number(t.id));
                this.selectedTags = Array.isArray(detail.selectedTags)
                    ? detail.selectedTags.map(Number).filter(id => allowedTagIds.includes(id))
                    : [];

                this.isSubmitting = false;
                this.isOpen = true;
                document.body.classList.add('overflow-hidden');
            },

            closeModal() {
                this.isOpen = false;
                document.body.classList.remove('overflow-hidden');
            },

            toggleTag(tagId) {
                const idx = this.selectedTags.indexOf(tagId);
                if (idx > -1) {
                    this.selectedTags.splice(idx, 1);
                } else {
                    this.selectedTags.push(tagId);
                }
            }
        };
    }
</script>
