<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { FormSelect, type SelectOption } from '@/components/form';
import BaseButton from '@/components/ui/BaseButton.vue';
import { buttonClasses } from '@/utils/buttonClasses';
import DocumentItem from '../../components/DocumentItem.vue';
import PagesNav from '../../components/PagesNav.vue';
import { useListRequest } from '../../composables/useListRequest';
import { documentsAddress, type DocumentsAsked } from '../../utils/documentsAddress';
import { openPage } from '../../utils/openPage';
import type { DocumentPage } from '../../types/transparency';

/**
 * `/transparencia/documentos`: every published document, for members only (the server decides on every
 * request). The server searches, filters and cuts the pages, and the address says what is on show, so
 * it survives a reload or going back and can be shared. Only the list is asked for: the focus stays on
 * the filter, how many there are is announced, and turning a page leads to the start of the new one.
 */
const props = defineProps<{
    documents: DocumentPage;
    pageUrl: string;
    portalUrl: string;
}>();

const SEARCH_MAX_LENGTH = 100;

const { t } = useI18n();
const uid = useId();

const filters = computed(() => props.documents.filters);
const text = ref(props.documents.filters.text);
const field = ref<HTMLInputElement | null>(null);
const results = ref<HTMLElement | null>(null);
const failed = ref<HTMLElement | null>(null);
/** Said to who does not see it: empty while the list is on its way, so the same words are news again */
const said = ref('');

/** The type and the year on show: the last ones chosen, whether their list has come or not */
const chosen = ref(filtersOfTheList());
/** The text as it was when it was sent, until its list comes */
let sent: string | null = null;
/** What was written when the filters were taken away, should that fail */
let cleared: string | null = null;

/** The address on its way: where to go when the list cannot come by itself */
let asked = props.pageUrl;
// Nothing written here is lost, since the address says it all
const { asking, failure, start } = useListRequest(() => openPage(asked));

/** With none published there is nothing to look for */
const hasDocuments = computed(() => filters.value.types.length > 0);
const isFiltered = computed(
    () => filters.value.text !== '' || filters.value.type !== null || filters.value.year !== null
);

const typeOptions = computed<SelectOption[]>(() =>
    filters.value.types.map((type) => ({
        value: type.type,
        label: t('transparency.documents.typeOption', { type: type.label, count: type.count }),
    }))
);
const yearOptions = computed<SelectOption[]>(() =>
    filters.value.years.map((year) => ({ value: year, label: String(year) }))
);

/** «27 documentos. Página 2 de 3» */
const found = computed(() => {
    const { total, page, pages } = props.documents;

    if (total === 0) {
        return t('transparency.documents.none');
    }

    const count = t('transparency.documents.count', { count: total }, total);

    return pages > 1 ? `${count}. ${t('transparency.lists.current', { page, pages })}` : count;
});

function filtersOfTheList(): { type: string | null; year: number | null } {
    const { type, year } = props.documents.filters;

    return { type, year };
}

function ask(changes: DocumentsAsked = {}, then?: () => void): void {
    asked = documentsAddress(props.pageUrl, {
        text: text.value.trim(),
        ...chosen.value,
        ...changes,
    });
    sent = text.value;
    said.value = '';
    const callbacks = start();

    router.get(
        asked,
        {},
        {
            only: ['documents'],
            preserveState: true,
            preserveScroll: true,
            ...callbacks,
            onSuccess: () => {
                callbacks.onSuccess();
                void nextTick(() => {
                    said.value = found.value;
                    then?.();
                });
            },
        }
    );
}

function chooseType(value: string | number | null): void {
    chosen.value.type = value === null || value === '' ? null : String(value);
    cleared = null;
    ask();
}

function chooseYear(value: string | number | null): void {
    chosen.value.year = value === null || value === '' ? null : Number(value);
    cleared = null;
    ask();
}

function search(): void {
    cleared = null;
    ask();
}

function clear(): void {
    cleared = text.value;
    text.value = '';
    chosen.value = { type: null, year: null };
    // The button pressed goes away with the filters
    ask({}, () => field.value?.focus({ preventScroll: true }));
}

function turn(to: number): void {
    if (asking.value || to < 1 || to > props.documents.pages) {
        return;
    }

    // What was searched for, not what is being written since
    ask({ text: filters.value.text, page: to }, () => {
        results.value?.scrollIntoView({ block: 'start', behavior: 'instant' });
        results.value?.focus({ preventScroll: true });
    });
}

// The list on show is still the one before: so are its filters. Whoever turned the page from below
// it would not see the message otherwise; the focus stays put
watch(
    failure,
    (now) => {
        if (now) {
            chosen.value = filtersOfTheList();

            if (cleared !== null && text.value === '') {
                text.value = cleared;
            }

            sent = null;
            cleared = null;
            failed.value?.scrollIntoView({ block: 'nearest', behavior: 'instant' });
        }
    },
    { flush: 'post' }
);

// Going back in the browser brings another search with it. What has been written since the last one
// was sent stays
watch(
    () => props.documents,
    ({ filters: now }, { filters: before }) => {
        if (now.text !== before.text && (sent === null || text.value === sent)) {
            text.value = now.text;
        }
        chosen.value = filtersOfTheList();
        sent = null;
        cleared = null;
        failure.value = null;
    }
);
</script>

<template>
    <div>
        <div class="bg-surface shadow dark:shadow-depth">
            <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                <Link
                    :href="portalUrl"
                    class="rounded-sm text-sm font-medium text-[var(--color-primary-link)] hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                >
                    ← {{ t('transparency.title') }}
                </Link>
                <h1 class="mt-2 text-3xl font-bold tracking-tight text-base-primary">
                    {{ t('transparency.documents.page') }}
                </h1>
            </div>
        </div>

        <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
            <div
                class="rounded-lg bg-surface p-4 shadow-sm sm:p-6 dark:shadow-depth"
                data-testid="transparency-documents-page"
            >
                <p v-if="!hasDocuments" class="text-base-secondary">
                    {{ t('transparency.documents.empty') }}
                </p>

                <template v-else>
                    <form
                        role="search"
                        class="grid gap-4 sm:max-lg:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1.5fr)_minmax(0,1fr)]"
                        @submit.prevent="search"
                    >
                        <div class="min-w-0 sm:max-lg:col-span-2">
                            <label
                                :for="`${uid}-text`"
                                class="mb-1 block text-sm font-medium text-base-secondary"
                            >
                                {{ t('transparency.documents.search') }}
                            </label>
                            <div class="flex gap-2">
                                <input
                                    :id="`${uid}-text`"
                                    ref="field"
                                    v-model="text"
                                    type="search"
                                    name="buscar"
                                    autocomplete="off"
                                    :maxlength="SEARCH_MAX_LENGTH"
                                    class="w-full min-w-0 rounded-md border border-default bg-surface px-4 py-2 text-base-primary shadow-sm transition-colors focus:border-primary-500 focus:outline-hidden focus:ring-2 focus:ring-primary-500"
                                />
                                <BaseButton type="submit" class="shrink-0">
                                    {{ t('transparency.documents.submit') }}
                                </BaseButton>
                            </div>
                        </div>
                        <div class="min-w-0">
                            <label
                                :for="`${uid}-type`"
                                class="mb-1 block text-sm font-medium text-base-secondary"
                            >
                                {{ t('transparency.documents.type') }}
                            </label>
                            <FormSelect
                                :id="`${uid}-type`"
                                :model-value="chosen.type"
                                :options="typeOptions"
                                :placeholder="t('transparency.documents.anyType')"
                                @update:model-value="chooseType"
                            />
                        </div>
                        <div class="min-w-0">
                            <label
                                :for="`${uid}-year`"
                                class="mb-1 block text-sm font-medium text-base-secondary"
                            >
                                {{ t('transparency.documents.year') }}
                            </label>
                            <FormSelect
                                :id="`${uid}-year`"
                                :model-value="chosen.year"
                                :options="yearOptions"
                                :placeholder="t('transparency.documents.anyYear')"
                                @update:model-value="chooseYear"
                            />
                        </div>
                    </form>

                    <section
                        ref="results"
                        tabindex="-1"
                        :aria-label="t('transparency.documents.results')"
                        class="mt-6 scroll-mt-24 focus:outline-none"
                    >
                        <div
                            class="flex min-h-[44px] flex-wrap items-center justify-between gap-x-4 gap-y-2"
                        >
                            <p
                                class="text-base-secondary"
                                data-testid="transparency-documents-found"
                            >
                                {{ found }}
                            </p>
                            <button
                                v-if="isFiltered"
                                type="button"
                                :class="buttonClasses({ variant: 'outline', size: 'sm' })"
                                data-testid="transparency-documents-clear"
                                @click="clear"
                            >
                                {{ t('transparency.documents.clear') }}
                            </button>
                        </div>
                        <p role="status" class="sr-only">{{ said }}</p>
                        <p
                            ref="failed"
                            role="alert"
                            class="scroll-mt-24"
                            :class="failure ? 'mt-2 text-sm text-error' : 'sr-only'"
                            data-testid="transparency-documents-failed"
                        >
                            {{ failure ? t('transparency.lists.retry') : '' }}
                        </p>

                        <div
                            v-if="documents.total > 0"
                            class="mt-3 divide-y divide-[var(--color-border)] overflow-hidden rounded-md border border-default"
                            :class="{
                                // Only when it takes a while: most lists come before it is seen
                                'opacity-60 transition-opacity delay-150 motion-reduce:transition-none':
                                    asking,
                            }"
                            :aria-busy="asking"
                        >
                            <section
                                v-for="group in documents.years"
                                :key="group.year"
                                :aria-labelledby="`${uid}-${group.year}`"
                                data-testid="transparency-documents-year"
                            >
                                <h2
                                    :id="`${uid}-${group.year}`"
                                    class="border-b border-default bg-muted px-4 py-1.5 text-sm font-semibold text-base-secondary sm:px-6"
                                >
                                    {{ group.year }}
                                </h2>
                                <ul class="divide-y divide-[var(--color-border)]" role="list">
                                    <DocumentItem
                                        v-for="document in group.documents"
                                        :key="document.id"
                                        :document="document"
                                    />
                                </ul>
                            </section>
                        </div>

                        <PagesNav
                            v-if="documents.pages > 1"
                            :page="documents.page"
                            :pages="documents.pages"
                            :label="t('transparency.documents.pagesLabel')"
                            :announces="false"
                            testid="transparency-documents"
                            @turn="turn"
                        />
                    </section>
                </template>
            </div>
        </div>
    </div>
</template>
