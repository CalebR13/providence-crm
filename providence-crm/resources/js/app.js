

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.data('globalSearch', (suggestionsUrl, resultsUrl) => ({
    open: false,
    query: '',
    results: [],
    activeIndex: -1,
    loading: false,
    debounceTimer: null,

    init() {
        this.$watch('query', (value) => {
            window.clearTimeout(this.debounceTimer);

            if (value.trim().length < 2) {
                this.results = [];
                this.activeIndex = -1;
                this.open = false;
                this.loading = false;
                return;
            }

            this.loading = true;
            this.open = true;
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
            this.open = true;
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
        this.open = false;
    },
}));

Alpine.start();
