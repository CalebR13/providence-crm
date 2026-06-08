

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.store('shell', {
    sidebarCollapsed: JSON.parse(window.localStorage.getItem('sidebarCollapsed') ?? 'false'),

    toggleSidebar() {
        this.sidebarCollapsed = !this.sidebarCollapsed;
        window.localStorage.setItem('sidebarCollapsed', JSON.stringify(this.sidebarCollapsed));
    },
});

const createGlobalSearch = (suggestionsUrl, resultsUrl) => ({
    query: '',
    results: [],
    activeIndex: -1,
    loading: false,
    debounceTimer: null,
    resultsOpen: false,

    init() {
        this.$watch('query', (value) => {
            window.clearTimeout(this.debounceTimer);

            if (value.trim().length < 2) {
                this.results = [];
                this.activeIndex = -1;
                this.resultsOpen = false;
                this.loading = false;
                return;
            }

            this.loading = true;
            this.resultsOpen = true;
            this.debounceTimer = window.setTimeout(() => this.fetchResults(), 180);
        });
    },

    async fetchResults() {
        const searchParams = new URLSearchParams({ q: this.query.trim() });

        try {
            const response = await fetch(`${suggestionsUrl}?${searchParams.toString()}`, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error('Search request failed');
            }

            const payload = await response.json();
            this.results = payload.results ?? [];
            this.activeIndex = this.results.length > 0 ? 0 : -1;
            this.resultsOpen = true;
        } catch {
            this.results = [];
            this.activeIndex = -1;
        } finally {
            this.loading = false;
        }
    },

    moveNext() {
        if (this.results.length === 0) {
            return;
        }

        this.activeIndex = (this.activeIndex + 1) % this.results.length;
    },

    movePrevious() {
        if (this.results.length === 0) {
            return;
        }

        this.activeIndex = this.activeIndex <= 0 ? this.results.length - 1 : this.activeIndex - 1;
    },

    submit() {
        if (this.activeIndex >= 0 && this.results[this.activeIndex]) {
            window.location.href = this.results[this.activeIndex].url;
            return;
        }

        if (this.query.trim().length === 0) {
            return;
        }

        const searchParams = new URLSearchParams({ q: this.query.trim() });
        window.location.href = `${resultsUrl}?${searchParams.toString()}`;
    },

    close() {
        this.resultsOpen = false;
    },
});

Alpine.data('globalSearch', createGlobalSearch);

Alpine.data('mobileGlobalSearch', (suggestionsUrl, resultsUrl) => ({
    ...createGlobalSearch(suggestionsUrl, resultsUrl),
    sheetOpen: false,

    openSheet() {
        this.sheetOpen = true;
        this.$nextTick(() => this.$refs.mobileSearchInput?.focus());
    },

    closeSheet() {
        this.sheetOpen = false;
        this.close();
    },

    submit() {
        if (this.activeIndex >= 0 && this.results[this.activeIndex]) {
            window.location.href = this.results[this.activeIndex].url;
            return;
        }

        if (this.query.trim().length === 0) {
            return;
        }

        const searchParams = new URLSearchParams({ q: this.query.trim() });
        window.location.href = `${resultsUrl}?${searchParams.toString()}`;
    },
}));

Alpine.data('personProfiles', (initialHasProvidenceProfile = false, initialProvidenceStatus = '') => ({
    hasProvidenceProfile: initialHasProvidenceProfile,
    providenceStatus: initialProvidenceStatus ?? '',

    isRecruitingStatus() {
        return ['prospect', 'applicant', 'did_not_attend'].includes(this.providenceStatus);
    },

    isAttendeeStatus() {
        return ['current_student', 'alumni', 'former_student'].includes(this.providenceStatus);
    },
}));

Alpine.start();
