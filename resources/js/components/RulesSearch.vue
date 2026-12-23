<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import { withHighlight } from '../utils/highlight';
import type { RuleSearchAnswer, RuleSearchHit } from '../types/transparency';

/**
 * The search box of the portal's rules block and of the rules' pages: asks the server (the site's
 * search limited to the articles of the statutes and the internal rules the person reads) and lists
 * the articles found. Each one opens its page at the article with the words searched for marked.
 * The snippet is drawn as plain pieces, never HTML. A new search cancels the one still on its way.
 */
const props = withDefaults(
    defineProps<{
        /** `GET /transparencia/normas/buscar` */
        url: string;
        /**
         * In the header of a page, whose grid has two columns from `lg` on: the box takes the second
         * one and the articles found, too wide for it, the whole row below
         */
        inHeader?: boolean;
        /** Members also find the proposals */
        forMembers?: boolean;
    }>(),
    { inHeader: false, forMembers: true }
);

const MIN_LENGTH = 2;

const { t } = useI18n();
const uid = useId();

type State = 'idle' | 'searching' | 'done' | 'failed' | 'tooMany' | 'tooShort';

const query = ref('');
const searched = ref('');
const state = ref<State>('idle');
const hits = ref<RuleSearchHit[]>([]);
const more = ref(false);
let controller: AbortController | null = null;

const status = computed<string>(() => {
    switch (state.value) {
        case 'searching':
            return t('transparency.rules.search.searching');
        case 'failed':
            return t('transparency.rules.search.failed');
        case 'tooMany':
            return t('transparency.rules.search.tooMany');
        case 'tooShort':
            return t('transparency.rules.search.tooShort', { min: MIN_LENGTH });
        case 'done':
            return hits.value.length === 0
                ? t('transparency.rules.search.none', { query: searched.value })
                : '';
        default:
            return '';
    }
});

async function search(): Promise<void> {
    const text = query.value.trim();
    controller?.abort();
    controller = null;

    if (Array.from(text).length < MIN_LENGTH) {
        hits.value = [];
        state.value = 'tooShort';
        return;
    }

    const current = new AbortController();
    controller = current;
    state.value = 'searching';

    try {
        const response = await fetch(`${props.url}?q=${encodeURIComponent(text)}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: current.signal,
        });

        if (response.status === 429) {
            hits.value = [];
            state.value = 'tooMany';
            return;
        }

        const answer = response.ok ? ((await response.json()) as RuleSearchAnswer) : null;
        if (answer === null || answer.failed) {
            hits.value = [];
            state.value = 'failed';
            return;
        }

        hits.value = answer.hits;
        more.value = answer.more;
        searched.value = text;
        state.value = 'done';
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }
        hits.value = [];
        state.value = 'failed';
    } finally {
        if (controller === current) {
            controller = null;
        }
    }
}

onBeforeUnmount(() => controller?.abort());
</script>

<template>
    <div :class="{ 'lg:contents': inHeader }" data-testid="transparency-rules-search">
        <div :class="{ 'lg:col-start-2 lg:row-start-1': inHeader }">
            <form role="search" class="flex flex-col gap-2 sm:flex-row" @submit.prevent="search">
                <label :for="`${uid}-query`" class="sr-only">
                    {{ t('transparency.rules.search.label') }}
                </label>
                <input
                    :id="`${uid}-query`"
                    v-model="query"
                    type="search"
                    name="q"
                    maxlength="200"
                    autocomplete="off"
                    :placeholder="t('transparency.rules.search.placeholder')"
                    :aria-describedby="`${uid}-hint`"
                    class="w-full min-w-0 rounded-md border border-default bg-surface px-4 py-2 text-base-primary shadow-sm transition-colors placeholder-base-muted focus:border-primary-500 focus:outline-hidden focus:ring-2 focus:ring-primary-500"
                />
                <BaseButton type="submit" :loading="state === 'searching'" class="shrink-0">
                    {{ t('transparency.rules.search.submit') }}
                </BaseButton>
            </form>
            <p :id="`${uid}-hint`" class="mt-1 text-sm text-base-muted">
                {{ t(`transparency.rules.search.${forMembers ? 'hint' : 'publicHint'}`) }}
            </p>

            <p
                role="status"
                :class="[
                    'text-sm',
                    status === '' ? 'sr-only' : 'mt-3',
                    state === 'failed' || state === 'tooMany'
                        ? 'text-error'
                        : 'text-base-secondary',
                ]"
                data-testid="transparency-rules-search-status"
            >
                {{ status }}
            </p>
        </div>

        <div
            v-if="state === 'done' && hits.length > 0"
            :class="['mt-3', { 'lg:col-span-full': inHeader }]"
        >
            <ul
                :aria-label="t('transparency.rules.search.results')"
                :class="
                    inHeader
                        ? 'grid gap-2 lg:grid-cols-2'
                        : 'divide-y divide-[var(--color-border)] rounded-md border border-default bg-surface'
                "
            >
                <li
                    v-for="hit in hits"
                    :key="hit.url"
                    :class="{ 'min-w-0 rounded-md border border-default': inHeader }"
                >
                    <Link
                        :href="withHighlight(hit.url, searched)"
                        class="block break-words rounded-md px-4 py-3 hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                    >
                        <span class="block font-medium text-[var(--color-primary-link)]">{{
                            hit.title
                        }}</span>
                        <span v-if="hit.meta" class="block text-sm text-base-muted">{{
                            hit.meta
                        }}</span>
                        <!-- Plain pieces: never rendered as HTML -->
                        <span
                            v-if="hit.snippet.length > 0"
                            class="mt-1 line-clamp-2 block text-sm text-base-secondary"
                        >
                            <template v-for="(segment, index) in hit.snippet" :key="index"
                                ><mark
                                    v-if="segment.match"
                                    class="rounded-sm bg-primary-light px-0.5 text-base-primary"
                                    >{{ segment.text }}</mark
                                ><template v-else>{{ segment.text }}</template></template
                            >
                        </span>
                    </Link>
                </li>
            </ul>
            <p v-if="more" class="mt-2 text-sm text-base-muted">
                {{ t('transparency.rules.search.more') }}
            </p>
        </div>
    </div>
</template>
