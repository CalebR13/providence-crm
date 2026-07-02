

import Alpine from 'alpinejs';
import htmx from 'htmx.org';

window.Alpine = Alpine;
window.htmx = htmx;

window.crmDrawers = {
    openRecordDrawer(drawerUrl, drawerKey = '', fallbackUrl = '') {
        const target = document.getElementById('record-drawer');

        if (!target || !drawerUrl || !window.htmx) {
            if (fallbackUrl) {
                window.location.href = fallbackUrl;
            }

            return;
        }

        if (drawerKey) {
            this.setDrawerParam(drawerKey);
        }

        window.htmx.ajax('GET', drawerUrl, {
            target: '#record-drawer',
            swap: 'innerHTML',
        });
    },

    closeRecordDrawer() {
        document.getElementById('record-drawer')?.replaceChildren();
        this.clearDrawerParam();
    },

    setDrawerParam(drawerKey, replace = false) {
        const url = new URL(window.location.href);
        url.searchParams.set('drawer', drawerKey);

        if (replace) {
            window.history.replaceState({ crmDrawer: true }, '', url.toString());
        } else {
            window.history.pushState({ crmDrawer: true }, '', url.toString());
        }
    },

    clearDrawerParam() {
        const url = new URL(window.location.href);

        if (!url.searchParams.has('drawer')) {
            return;
        }

        url.searchParams.delete('drawer');
        window.history.replaceState({ crmDrawer: false }, '', url.toString());
    },

    drawerUrlForKey(drawerKey) {
        const target = document.getElementById('record-drawer');
        const urls = {
            'people.create': target?.dataset.peopleCreateUrl,
            'churches.create': target?.dataset.churchesCreateUrl,
            'recruiting-activities.create': target?.dataset.recruitingActivitiesCreateUrl,
        };

        if (urls[drawerKey]) {
            return urls[drawerKey];
        }

        const [resource, id] = (drawerKey ?? '').split(':');
        const templates = {
            people: target?.dataset.peopleDrawerUrlTemplate,
            churches: target?.dataset.churchesDrawerUrlTemplate,
        };

        if (!id || !templates[resource]) {
            return '';
        }

        return templates[resource].replace('__ID__', encodeURIComponent(id));
    },

    syncParamFromDrawer(target) {
        const drawerKey = target?.querySelector('[data-drawer-key]')?.dataset.drawerKey;

        if (drawerKey) {
            this.setDrawerParam(drawerKey, true);
        }
    },

    openFromCurrentUrl() {
        const drawerKey = new URL(window.location.href).searchParams.get('drawer');
        const drawerUrl = this.drawerUrlForKey(drawerKey);

        if (drawerUrl) {
            this.openRecordDrawer(drawerUrl);
        }
    },
};

document.body.addEventListener('htmx:configRequest', (event) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;

    if (token) {
        event.detail.headers['X-CSRF-TOKEN'] = token;
    }
});

document.body.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-record-drawer-link]');

    if (!link) {
        return;
    }

    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();
    window.crmDrawers?.openRecordDrawer(link.getAttribute('hx-get'), link.dataset.drawerKey, link.href);
}, true);

document.body.addEventListener('htmx:beforeSwap', (event) => {
    if (event.detail.xhr.status === 422) {
        event.detail.shouldSwap = true;
        event.detail.isError = false;
    }
});

document.body.addEventListener('htmx:afterSwap', (event) => {
    if (event.detail.target?.id === 'record-drawer') {
        Alpine.initTree(event.detail.target);
        window.crmDrawers?.syncParamFromDrawer(event.detail.target);
    }
});

window.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        window.crmDrawers?.closeRecordDrawer();
    }
});

window.addEventListener('popstate', () => {
    document.getElementById('record-drawer')?.replaceChildren();
    window.crmDrawers?.openFromCurrentUrl();
});

document.addEventListener('DOMContentLoaded', () => {
    window.crmDrawers?.openFromCurrentUrl();
});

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

        this.showAllResults();
    },

    showAllResults() {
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

        this.showAllResults();
    },
}));

Alpine.data('personProfiles', (initialProfileEnabled = true, initialProfileStatus = '') => ({
    profileStatus: initialProfileStatus ?? '',

    isRecruitingStatus() {
        return ['prospect', 'applicant', 'did_not_attend'].includes(this.profileStatus);
    },

    isAttendeeStatus() {
        return ['current_student', 'alumni', 'former_student'].includes(this.profileStatus);
    },
}));

Alpine.data('churchFilterSelect', ({ name, searchUrl, selectedId = '', selectedLabel = '', emptyLabel = 'All churches' }) => ({
    name,
    searchUrl,
    emptyLabel,
    selectedId: selectedId ? String(selectedId) : '',
    selectedLabel: selectedLabel ?? '',
    query: selectedLabel ?? '',
    options: [],
    open: false,
    loading: false,

    async fetchOptions() {
        const trimmedQuery = this.query.trim();

        if (trimmedQuery.length > 0 && trimmedQuery.length < 2) {
            this.options = [];
            return;
        }

        const searchParams = new URLSearchParams();

        if (trimmedQuery.length >= 2) {
            searchParams.set('q', trimmedQuery);
        }

        this.loading = true;

        try {
            const response = await fetch(`${this.searchUrl}?${searchParams.toString()}`, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error('Church search failed');
            }

            const payload = await response.json();
            this.options = payload.results ?? [];
        } catch {
            this.options = [];
        } finally {
            this.loading = false;
        }
    },

    selectChurch(church) {
        this.selectedId = church.id;
        this.selectedLabel = church.name;
        this.query = church.name;
        this.open = false;
    },

    clearSelection() {
        this.selectedId = '';
        this.selectedLabel = '';
        this.query = '';
        this.options = [];
        this.open = false;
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
                htmx.process(importedRow);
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

Alpine.data('powerTable', ({ rowsId, initialNextUrl = '', resource = 'table', createUrl = '', createDrawerUrl = '', createDrawerKey = '', initialDensity = 'compact', densityCookieName = '', perPageCookieName = '', preferenceCookieScope = 'guest', filterDrawerUrl = '', filterDrawerTarget = '#filter-drawer' }) => ({
    rowsId,
    resource,
    createUrl,
    createDrawerUrl,
    createDrawerKey,
    nextUrl: initialNextUrl,
    loading: false,
    error: false,
    observer: null,
    filtersOpen: false,
    columnsOpen: false,
    viewsOpen: false,
    settingsOpen: false,
    selectedRows: [],
    bulkCopyMessage: '',
    bulkCopyMessageTimeout: null,
    density: initialDensity === 'comfortable' ? 'comfortable' : 'compact',
    densityCookieName,
    perPageCookieName,
    preferenceCookieScope,
    filterDrawerUrl,
    filterDrawerTarget,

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
                htmx.process(importedRow);
            });

            this.syncBulkCheckbox();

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
            this.openFilters();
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
            if (window.crmDrawers && this.createDrawerUrl) {
                window.crmDrawers.openRecordDrawer(this.createDrawerUrl, this.createDrawerKey, this.createUrl);
            } else {
                window.location.href = this.createUrl;
            }
        }
    },

    closePanels() {
        this.filtersOpen = false;
        this.columnsOpen = false;
        this.viewsOpen = false;
        this.settingsOpen = false;

        if (this.filterDrawerUrl) {
            document.querySelector(this.filterDrawerTarget)?.replaceChildren();
        }
    },

    openFilters() {
        if (!this.filterDrawerUrl) {
            this.filtersOpen = true;

            return;
        }

        this.filtersOpen = true;

        if (window.htmx) {
            window.htmx.ajax('GET', this.filterDrawerUrl, {
                target: this.filterDrawerTarget,
                swap: 'innerHTML',
            });
        }
    },

    toggleDensity() {
        this.setDensity(this.density === 'compact' ? 'comfortable' : 'compact');
    },

    setDensity(density) {
        this.density = density === 'comfortable' ? 'comfortable' : 'compact';

        try {
            window.localStorage.setItem('crm:table:density', this.density);
        } catch {
            // The cookie is the source for server-rendered table density.
        }

        if (this.densityCookieName) {
            document.cookie = `${encodeURIComponent(this.densityCookieName)}=${encodeURIComponent(`${this.preferenceCookieScope}:${this.density}`)}; Max-Age=31536000; Path=/; SameSite=Lax`;
        }
    },

    setPerPage(event) {
        const form = event.target.form;

        if (this.perPageCookieName) {
            document.cookie = `${encodeURIComponent(this.perPageCookieName)}=${encodeURIComponent(`${this.preferenceCookieScope}:${event.target.value}`)}; Max-Age=31536000; Path=/; SameSite=Lax`;
        }

        if (form?.requestSubmit) {
            form.requestSubmit();
            return;
        }

        form?.submit();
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

    syncBulkCheckbox() {
        const checkboxes = Array.from(this.$root.querySelectorAll(`#${this.rowsId} .row-checkbox`));
        const visibleIds = checkboxes.map((checkbox) => checkbox.value);
        const selectedVisibleCount = visibleIds.filter((id) => this.selectedRows.includes(id)).length;
        const bulkCheckbox = this.$root.querySelector('.bulk-select-checkbox');

        if (!bulkCheckbox) {
            return;
        }

        bulkCheckbox.checked = visibleIds.length > 0 && selectedVisibleCount === visibleIds.length;
        bulkCheckbox.indeterminate = selectedVisibleCount > 0 && selectedVisibleCount < visibleIds.length;
    },

    clearSelection() {
        this.selectedRows = [];
        this.bulkCopyMessage = '';
        this.syncBulkCheckbox();
    },

    async copySelectedEmails() {
        const rows = Array.from(this.$root.querySelectorAll('[data-row-id]'));
        const emails = this.selectedRows
            .map((id) => rows.find((row) => row.dataset.rowId === id)?.dataset.email)
            .filter((email) => email && email.includes('@'));

        if (emails.length === 0) {
            this.showBulkCopyMessage('No emails to copy');
            return;
        }

        try {
            await navigator.clipboard.writeText(emails.join(', '));
            this.showBulkCopyMessage(`${emails.length} ${emails.length === 1 ? 'email' : 'emails'} copied`);
        } catch {
            this.showBulkCopyMessage('Unable to copy emails');
        }
    },

    showBulkCopyMessage(message) {
        this.bulkCopyMessage = message;

        if (this.bulkCopyMessageTimeout) {
            clearTimeout(this.bulkCopyMessageTimeout);
        }

        this.bulkCopyMessageTimeout = setTimeout(() => {
            this.bulkCopyMessage = '';
            this.bulkCopyMessageTimeout = null;
        }, 2200);
    },

}));

Alpine.start();
