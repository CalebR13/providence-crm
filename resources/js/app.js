

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.store('shell', {
    sidebarCollapsed: document.documentElement.dataset.crmSidebarCollapsed === 'true',

    init() {
        this.sidebarCollapsed = this.readSidebarPreference();
        this.applySidebarPreference(this.sidebarCollapsed);
        this.writeSidebarPreference(this.sidebarCollapsed);
    },

    shellElement() {
        return document.querySelector('[data-sidebar-storage-key][data-sidebar-cookie-name]');
    },

    readSidebarPreference() {
        const storageKey = this.shellElement()?.dataset.sidebarStorageKey;

        if (storageKey) {
            try {
                const value = window.localStorage.getItem(storageKey);

                if (value === 'collapsed' || value === 'expanded') {
                    return value === 'collapsed';
                }
            } catch {
                // Fall back to the server-rendered cookie state below.
            }
        }

        return document.documentElement.dataset.crmSidebarCollapsed === 'true';
    },

    applySidebarPreference(value) {
        document.documentElement.dataset.crmSidebarCollapsed = value ? 'true' : 'false';
    },

    writeSidebarPreference(value) {
        const shell = this.shellElement();
        const preference = value ? 'collapsed' : 'expanded';

        if (shell?.dataset.sidebarStorageKey) {
            try {
                window.localStorage.setItem(shell.dataset.sidebarStorageKey, preference);
            } catch {
                // Browsers can disable localStorage; the cookie still prevents layout jank.
            }
        }

        if (shell?.dataset.sidebarCookieName) {
            document.cookie = `${encodeURIComponent(shell.dataset.sidebarCookieName)}=${preference}; Max-Age=31536000; Path=/; SameSite=Lax`;
        }
    },

    toggleSidebar() {
        this.sidebarCollapsed = !this.sidebarCollapsed;
        this.applySidebarPreference(this.sidebarCollapsed);
        this.writeSidebarPreference(this.sidebarCollapsed);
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
        this.$nextTick(() => {
            const input = this.$refs.searchInput;

            if (!input) {
                return;
            }

            window.addEventListener('keydown', (event) => {
                const isSearchShortcut = (event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k';

                if (!isSearchShortcut || !this.isVisible(input) || this.isTypingTarget(event.target, input)) {
                    return;
                }

                event.preventDefault();
                input.focus();
                input.select();

                if (this.query.trim().length >= 2) {
                    this.resultsOpen = true;
                }
            });
        });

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

    isVisible(element) {
        return Boolean(element.offsetWidth || element.offsetHeight || element.getClientRects().length);
    },

    isTypingTarget(target, searchInput) {
        if (target === searchInput || !(target instanceof HTMLElement)) {
            return false;
        }

        return Boolean(target.closest('input, textarea, select, [contenteditable="true"]'));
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

Alpine.data('infiniteTable', (rowsId, initialNextUrl = '') => ({
    rowsId,
    nextUrl: initialNextUrl,
    loading: false,
    error: false,
    observer: null,

    init() {
        this.$nextTick(() => {
            if (!this.$refs.sentinel) {
                return;
            }

            this.observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    this.loadMore();
                }
            }, { root: this.$refs.scrollContainer ?? null, rootMargin: '700px 0px' });

            this.observer.observe(this.$refs.sentinel);
        });
    },

    async loadMore() {
        if (this.loading || !this.nextUrl) {
            return;
        }

        this.loading = true;
        this.error = false;

        try {
            const response = await fetch(this.nextUrl, {
                headers: {
                    'Accept': 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error('Next page request failed');
            }

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const currentRows = document.getElementById(this.rowsId);
            const incomingRows = page.getElementById(this.rowsId);

            if (!currentRows || !incomingRows) {
                throw new Error('Next page rows were not found');
            }

            Array.from(incomingRows.children).forEach((row) => {
                const importedRow = document.importNode(row, true);
                currentRows.appendChild(importedRow);
                Alpine.initTree(importedRow);
            });

            const pagination = page.getElementById(`${this.rowsId}-pagination`);
            this.nextUrl = pagination?.dataset.nextUrl ?? '';

            if (!this.nextUrl) {
                this.observer?.disconnect();
            }
        } catch {
            this.error = true;
        } finally {
            this.loading = false;
        }
    },
}));

Alpine.data('powerTable', ({ rowsId, initialNextUrl = '', resource = 'table', createUrl = '', initialDensity = 'compact', densityCookieName = '' }) => ({
    rowsId,
    resource,
    createUrl,
    nextUrl: initialNextUrl,
    loading: false,
    error: false,
    observer: null,
    filtersOpen: false,
    columnsOpen: false,
    viewsOpen: false,
    settingsOpen: false,
    previewOpen: false,
    selectedRows: [],
    preview: {},
    density: initialDensity === 'comfortable' ? 'comfortable' : 'compact',
    densityCookieName,

    get densityClass() {
        return this.density === 'compact' ? 'crm-density-compact' : '';
    },

    init() {
        this.$nextTick(() => {
            if (!this.$refs.sentinel) {
                return;
            }

            this.observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    this.loadMore();
                }
            }, { root: this.$refs.scrollContainer ?? null, rootMargin: '700px 0px' });

            this.observer.observe(this.$refs.sentinel);
        });
    },

    async loadMore() {
        if (this.loading || !this.nextUrl) {
            return;
        }

        this.loading = true;
        this.error = false;

        try {
            const response = await fetch(this.nextUrl, {
                headers: {
                    'Accept': 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error('Next page request failed');
            }

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const currentRows = document.getElementById(this.rowsId);
            const incomingRows = page.getElementById(this.rowsId);

            if (!currentRows || !incomingRows) {
                throw new Error('Next page rows were not found');
            }

            Array.from(incomingRows.children).forEach((row) => {
                const importedRow = document.importNode(row, true);
                currentRows.appendChild(importedRow);
                Alpine.initTree(importedRow);
            });

            const pagination = page.getElementById(`${this.rowsId}-pagination`);
            this.nextUrl = pagination?.dataset.nextUrl ?? '';

            if (!this.nextUrl) {
                this.observer?.disconnect();
            }
        } catch {
            this.error = true;
        } finally {
            this.loading = false;
        }
    },

    handleShortcut(event) {
        const target = event.target;
        const isTyping = ['INPUT', 'TEXTAREA', 'SELECT'].includes(target?.tagName) || target?.isContentEditable;

        if (event.key === 'Escape') {
            this.closePanels();
            return;
        }

        if (isTyping || event.metaKey || event.ctrlKey || event.altKey) {
            return;
        }

        if (event.key === '/') {
            event.preventDefault();
            this.$refs.quickSearch?.focus();
        }

        if (event.key.toLowerCase() === 'f') {
            event.preventDefault();
            this.filtersOpen = true;
        }

        if (event.key.toLowerCase() === 'v') {
            event.preventDefault();
            this.viewsOpen = !this.viewsOpen;
            this.columnsOpen = false;
        }

        if (event.key.toLowerCase() === 'c') {
            event.preventDefault();
            this.columnsOpen = !this.columnsOpen;
            this.viewsOpen = false;
        }

        if (event.key.toLowerCase() === 'n' && this.createUrl) {
            event.preventDefault();
            window.location.href = this.createUrl;
        }
    },

    closePanels() {
        this.filtersOpen = false;
        this.columnsOpen = false;
        this.viewsOpen = false;
        this.settingsOpen = false;
        this.previewOpen = false;
    },

    toggleDensity() {
        this.setDensity(this.density === 'compact' ? 'comfortable' : 'compact');
    },

    setDensity(density) {
        this.density = density === 'comfortable' ? 'comfortable' : 'compact';

        try {
            window.localStorage.setItem(`crm:${this.resource}:density`, this.density);
        } catch {
            // The cookie is the source for server-rendered table density.
        }

        if (this.densityCookieName) {
            document.cookie = `${encodeURIComponent(this.densityCookieName)}=${this.density}; Max-Age=31536000; Path=/; SameSite=Lax`;
        }
    },

    toggleVisibleRows(event) {
        const checked = event.target.checked;
        const checkboxes = Array.from(this.$root.querySelectorAll(`#${this.rowsId} .row-checkbox`));
        const visibleIds = checkboxes.map((checkbox) => checkbox.value);

        if (checked) {
            this.selectedRows = Array.from(new Set([...this.selectedRows, ...visibleIds]));
            return;
        }

        this.selectedRows = this.selectedRows.filter((id) => !visibleIds.includes(id));
    },

    clearSelection() {
        this.selectedRows = [];
    },

    copySelectedEmails() {
        const rows = Array.from(this.$root.querySelectorAll('[data-row-id]'));
        const emails = this.selectedRows
            .map((id) => rows.find((row) => row.dataset.rowId === id)?.dataset.email)
            .filter(Boolean);

        if (emails.length === 0) {
            return;
        }

        navigator.clipboard?.writeText(emails.join(', '));
    },

    openPreview(row) {
        if (!row) {
            return;
        }

        this.preview = {
            id: row.dataset.rowId,
            name: row.dataset.name,
            primary: row.dataset.primary,
            secondary: row.dataset.secondary,
            email: row.dataset.email,
            phone: row.dataset.phone,
            url: row.dataset.url,
        };
        this.previewOpen = true;

        const key = `crm:${this.resource}:recentlyViewed`;
        const recent = JSON.parse(window.localStorage.getItem(key) ?? '[]')
            .filter((id) => id !== this.preview.id);
        recent.unshift(this.preview.id);
        window.localStorage.setItem(key, JSON.stringify(recent.slice(0, 20)));
    },
}));

Alpine.start();
