<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import HelpLink from '@/components/knowledge/HelpLink.vue';
import { useNotifications } from '@/composables/useNotifications';
import ArticleText from '../../components/ArticleText.vue';
import HighlightedText from '../../components/HighlightedText.vue';
import RulesSearch from '../../components/RulesSearch.vue';
import { formatCalendarDay } from '../../utils/calendarDay';
import { highlightQueryFromUrl, highlightTerms, highlightWords } from '../../utils/highlight';
import type { RuleArticle, RuleBook, RuleVersionSummary } from '../../types/transparency';

/**
 * `/transparencia/estatutos` and `/transparencia/normas-de-regimen-interno` (the server decides on
 * every request who reads them; whoever is not a member gets the version in force alone, without its
 * copy, while the board makes it public): one published version of the rules with the
 * index of its articles, an anchor per article with a button to copy its address, and the other
 * published versions (the proposal, repealed ones), when there are any, to read. The version in force
 * is the usual thing and says so with a label by the title; a band of colour warns that any other one
 * does not rule. A search box looks in the articles of the rules; an address coming from it (`?resaltar=…`) marks the words searched for, in the
 * browser, over the text.
 */
const props = withDefaults(
    defineProps<{
        book: RuleBook;
        pageUrl: string;
        portalUrl: string;
        /** The search of the rules; without it, no search box */
        searchUrl?: string;
        forMembers?: boolean;
    }>(),
    { searchUrl: undefined, forMembers: true }
);

const { t, locale } = useI18n();
const notifications = useNotifications();
const page = usePage();

/** What was searched for, from the address; «Quitar el resaltado» drops it until the next visit */
const highlightQuery = computed<string>(() =>
    highlightQueryFromUrl(typeof page.url === 'string' ? page.url : undefined)
);
const highlightCleared = ref(false);
const highlighted = computed<string[]>(() =>
    highlightCleared.value ? [] : highlightTerms(highlightQuery.value)
);
/** The words marked, as written and quoted: «cuotas», «socio» */
const highlightedWords = computed<string>(() =>
    highlightWords(highlightQuery.value)
        .map((word) => t('transparency.rules.search.quoted', { word }))
        .join(', ')
);
watch(
    () => page.url,
    () => {
        highlightCleared.value = false;
    }
);

type Entry =
    | { type: 'heading'; id: string; level: number; text: string }
    | { type: 'article'; level: number; article: RuleArticle };

/** Headings where they change, each before the articles under it, then the articles */
const entries = computed<Entry[]>(() => {
    const result: Entry[] = [];
    let previous: string[] = [];

    props.book.articles.forEach((article) => {
        article.headings.forEach((heading, level) => {
            const path = article.headings.slice(0, level + 1);
            if (path.join('\n') !== previous.slice(0, level + 1).join('\n')) {
                result.push({
                    type: 'heading',
                    id: `apartado-${result.length}`,
                    level,
                    text: heading,
                });
            }
        });
        previous = article.headings;
        result.push({ type: 'article', level: article.headings.length, article });
    });

    return result;
});

function day(value: string | null): string {
    return value === null ? '' : formatCalendarDay(value, locale.value);
}

/** «Artículo 3. Fines» */
function articleName(article: RuleArticle): string {
    return article.title === null ? article.label : `${article.label}. ${article.title}`;
}

/** h2 for titles, h3 for chapters…; an article one level under its innermost heading */
function headingTag(level: number): string {
    return `h${Math.min(2 + level, 6)}`;
}

function versionUrl(version: RuleVersionSummary): string {
    return `${props.pageUrl}?version=${encodeURIComponent(version.id)}`;
}

function versionDescription(version: RuleVersionSummary): string {
    switch (version.status) {
        case 'proposed':
            return version.assemblyOn
                ? t('transparency.rules.proposedFor', { date: day(version.assemblyOn) })
                : t('transparency.rules.statuses.proposed');
        case 'in_force':
            return t('transparency.rules.page.inForceSince', { date: day(version.approvedOn) });
        case 'repealed':
            return version.repealedOn
                ? t('transparency.rules.page.repealedOn', { date: day(version.repealedOn) })
                : t('transparency.rules.statuses.repealed');
    }

    return '';
}

/** The article's address: with the version only when it is not the one the page opens with */
function articleUrl(article: RuleArticle): string {
    const version =
        props.book.isDefault || props.book.current === null
            ? ''
            : `?version=${encodeURIComponent(props.book.current.id)}`;

    return `${window.location.origin}${props.pageUrl}${version}#${article.anchor}`;
}

async function copyLink(article: RuleArticle): Promise<void> {
    try {
        await navigator.clipboard.writeText(articleUrl(article));
        notifications.success(t('transparency.rules.page.copied'));
    } catch {
        notifications.error(t('transparency.rules.page.copyFailed'));
    }
}

/** Index entries step in with each level of heading */
const indentClasses = ['ps-0', 'ps-3', 'ps-6', 'ps-9'];

/** The versions that need a warning */
const bandClasses: Record<Exclude<RuleVersionSummary['status'], 'in_force'>, string> = {
    proposed: 'bg-warning-bg',
    // Grey on the header's own grey would go unnoticed
    repealed: 'border border-[var(--color-text-muted)] bg-muted',
};

/** One version is nothing to choose from, unless the page shows none: a repealed one alone */
const offersVersions = computed(
    () => props.book.versions.length > (props.book.current === null ? 0 : 1)
);

/** When the version shown was approved and put in the register, as sentences; empty with neither */
const shownDates = computed<string>(() => {
    const { kind, current } = props.book;
    const known: [string, string | null | undefined][] = [
        ['approvedOn', current?.approvedOn],
        ['registeredOn', current?.registeredOn],
    ];

    return known
        .filter((fact): fact is [string, string] => typeof fact[1] === 'string')
        .map(([key, date]) => t(`transparency.rules.block.${key}.${kind}`, { date: day(date) }))
        .join(' ');
});

/** While another version is shown, whether there is one in force to go back to: the page opens with it */
const inForceElsewhere = computed(
    () =>
        props.book.current?.status !== 'in_force' &&
        props.book.versions.some((version) => version.status === 'in_force')
);

/** Beside the text from `lg` on; above it on narrower screens, where a long index starts folded */
const indexOpen = window.matchMedia('(min-width: 1024px)').matches;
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
                <!-- From `lg` on, the search box to the right, up to the edge of the content below -->
                <div
                    :class="[
                        'mt-2',
                        { 'lg:grid lg:grid-cols-[minmax(0,1fr)_28rem] lg:gap-x-8': searchUrl },
                    ]"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                            <h1 class="min-w-0 text-3xl font-bold tracking-tight text-base-primary">
                                {{ t(`transparency.rules.kinds.${book.kind}`) }}
                            </h1>
                            <p
                                v-if="book.current?.status === 'in_force'"
                                class="shrink-0 rounded bg-success-bg px-2 py-0.5 text-sm font-medium text-base-primary"
                                data-testid="transparency-rules-in-force"
                            >
                                {{ t('transparency.rules.statuses.in_force') }}
                            </p>
                            <HelpLink guide="transparency.site.rules" class="shrink-0" />
                        </div>

                        <p
                            v-if="book.current?.status === 'in_force'"
                            class="mt-2 break-words text-base-secondary"
                            data-testid="transparency-rules-version"
                        >
                            {{ book.current.name }}{{ shownDates === '' ? '' : ` · ${shownDates}` }}
                            <a
                                v-if="book.current.copyUrl"
                                :href="book.current.copyUrl"
                                class="whitespace-nowrap rounded-sm font-medium text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                                data-testid="transparency-rules-copy"
                                >{{ t('transparency.rules.copy') }}</a
                            >
                        </p>

                        <div
                            v-else-if="book.current"
                            :class="[
                                'mt-3 break-words rounded-md px-3 py-2 text-sm text-base-primary',
                                bandClasses[book.current.status],
                            ]"
                            data-testid="transparency-rules-status"
                        >
                            <p class="font-medium">
                                {{ book.current.name }} ·
                                {{ t(`transparency.rules.statuses.${book.current.status}`) }}
                            </p>
                            <p v-if="book.current.status === 'proposed' && book.current.assemblyOn">
                                {{
                                    t('transparency.rules.page.proposalNotice', {
                                        date: day(book.current.assemblyOn),
                                    })
                                }}
                            </p>
                            <p v-if="shownDates !== ''">{{ shownDates }}</p>
                            <p v-if="book.current.status === 'repealed' && book.current.repealedOn">
                                {{
                                    t('transparency.rules.page.repealedOn', {
                                        date: day(book.current.repealedOn),
                                    })
                                }}
                            </p>
                            <p
                                v-if="book.current.copyUrl || inForceElsewhere"
                                class="mt-1 flex flex-wrap gap-x-4 gap-y-1"
                            >
                                <Link
                                    v-if="inForceElsewhere"
                                    :href="pageUrl"
                                    class="rounded-sm font-medium text-base-primary underline underline-offset-2 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                                    data-testid="transparency-rules-read-in-force"
                                    >{{ t('transparency.rules.page.readInForce') }}</Link
                                >
                                <a
                                    v-if="book.current.copyUrl"
                                    :href="book.current.copyUrl"
                                    class="rounded-sm font-medium text-base-primary underline underline-offset-2 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                                    data-testid="transparency-rules-copy"
                                    >{{ t('transparency.rules.copy') }}</a
                                >
                            </p>
                        </div>
                    </div>

                    <RulesSearch
                        v-if="searchUrl"
                        :url="searchUrl"
                        :for-members="forMembers"
                        in-header
                        class="mt-4"
                    />

                    <p
                        v-if="highlighted.length > 0"
                        class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-base-secondary lg:col-span-full"
                        data-testid="transparency-rules-highlight"
                    >
                        <span class="min-w-0 break-words">{{
                            t('transparency.rules.search.highlighted', { words: highlightedWords })
                        }}</span>
                        <button
                            type="button"
                            class="rounded-sm font-medium text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                            @click="highlightCleared = true"
                        >
                            {{ t('transparency.rules.search.clear') }}
                        </button>
                    </p>
                </div>
            </div>
        </div>

        <div class="mx-auto grid max-w-7xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-4 lg:px-8">
            <aside class="min-w-0 lg:col-span-1">
                <div
                    class="space-y-4 lg:sticky lg:top-24 lg:flex lg:max-h-[calc(100vh-8rem)] lg:flex-col"
                >
                    <details
                        v-if="book.articles.length > 0"
                        class="group rounded-lg bg-surface p-4 shadow-sm lg:min-h-0 lg:overflow-y-auto dark:shadow-depth"
                        :open="indexOpen"
                    >
                        <summary class="cursor-pointer font-semibold text-base-primary">
                            {{ t('transparency.rules.page.index') }}
                        </summary>
                        <nav
                            :aria-label="t('transparency.rules.page.index')"
                            data-testid="transparency-rules-index"
                        >
                            <ol class="mt-3 space-y-1 text-sm">
                                <li
                                    v-for="entry in entries"
                                    :key="
                                        entry.type === 'heading' ? entry.id : entry.article.anchor
                                    "
                                >
                                    <a
                                        :href="
                                            entry.type === 'heading'
                                                ? `#${entry.id}`
                                                : `#${entry.article.anchor}`
                                        "
                                        :class="[
                                            'block rounded-sm py-0.5 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
                                            entry.type === 'heading'
                                                ? 'pt-2 font-semibold text-base-primary'
                                                : 'text-base-secondary',
                                            indentClasses[
                                                Math.min(entry.level, indentClasses.length - 1)
                                            ],
                                        ]"
                                    >
                                        {{
                                            entry.type === 'heading'
                                                ? entry.text
                                                : articleName(entry.article)
                                        }}
                                    </a>
                                </li>
                            </ol>
                        </nav>
                    </details>

                    <!-- Outside what folds, so it is right under a folded index; from `lg` on each one
                         scrolls on its own, so a long index never pushes this one away -->
                    <div
                        v-if="offersVersions"
                        class="rounded-lg bg-surface p-4 shadow-sm lg:max-h-[35vh] lg:shrink-0 lg:overflow-y-auto dark:shadow-depth"
                    >
                        <h2 class="font-semibold text-base-primary">
                            {{ t('transparency.rules.page.versions') }}
                        </h2>
                        <ul
                            class="mt-3 space-y-2 text-sm"
                            data-testid="transparency-rules-versions"
                        >
                            <li v-for="version in book.versions" :key="version.id">
                                <Link
                                    :href="versionUrl(version)"
                                    :aria-current="
                                        book.current?.id === version.id ? 'page' : undefined
                                    "
                                    :class="[
                                        'block rounded-md px-2 py-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
                                        book.current?.id === version.id
                                            ? 'bg-primary-500/10 text-base-primary'
                                            : 'text-base-secondary hover:bg-muted',
                                    ]"
                                >
                                    <span class="block break-words font-medium">{{
                                        version.name
                                    }}</span>
                                    <span class="block text-base-secondary">{{
                                        versionDescription(version)
                                    }}</span>
                                </Link>
                            </li>
                        </ul>
                    </div>
                </div>
            </aside>

            <div class="min-w-0 lg:col-span-3">
                <p
                    v-if="book.current === null"
                    class="rounded-lg bg-surface p-6 text-center text-base-secondary shadow-sm dark:shadow-depth"
                    data-testid="transparency-rules-empty"
                >
                    {{
                        book.versions.length === 0
                            ? t(`transparency.rules.page.empty.${book.kind}`)
                            : t('transparency.rules.block.noneInForce')
                    }}
                </p>

                <div v-else class="space-y-4">
                    <template
                        v-for="entry in entries"
                        :key="entry.type === 'heading' ? entry.id : entry.article.anchor"
                    >
                        <component
                            :is="headingTag(entry.level)"
                            v-if="entry.type === 'heading'"
                            :id="entry.id"
                            :class="[
                                'scroll-mt-24 font-semibold text-base-primary',
                                entry.level === 0 ? 'pt-4 text-xl' : 'pt-2 text-lg',
                            ]"
                        >
                            {{ entry.text }}
                        </component>
                        <article
                            v-else
                            :id="entry.article.anchor"
                            class="scroll-mt-24 rounded-lg bg-surface p-4 shadow-sm target:ring-2 target:ring-primary-500 sm:p-6 dark:shadow-depth"
                        >
                            <div class="mb-2 flex items-start justify-between gap-3">
                                <component
                                    :is="headingTag(entry.level)"
                                    class="text-lg font-semibold text-base-primary"
                                >
                                    <HighlightedText
                                        :text="articleName(entry.article)"
                                        :terms="highlighted"
                                    />
                                </component>
                                <button
                                    type="button"
                                    class="shrink-0 rounded-md p-1.5 text-base-muted hover:bg-muted hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                                    :aria-label="
                                        t('transparency.rules.page.copyLink', {
                                            article: entry.article.label,
                                        })
                                    "
                                    :title="
                                        t('transparency.rules.page.copyLink', {
                                            article: entry.article.label,
                                        })
                                    "
                                    :data-testid="`copy-${entry.article.anchor}`"
                                    @click="copyLink(entry.article)"
                                >
                                    <svg
                                        class="h-5 w-5"
                                        xmlns="http://www.w3.org/2000/svg"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.5"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        aria-hidden="true"
                                    >
                                        <path
                                            d="M10 13a5 5 0 0 0 7.07 0l3-3a5 5 0 0 0-7.07-7.07l-1.5 1.5"
                                        />
                                        <path
                                            d="M14 11a5 5 0 0 0-7.07 0l-3 3a5 5 0 0 0 7.07 7.07l1.5-1.5"
                                        />
                                    </svg>
                                </button>
                            </div>
                            <ArticleText :blocks="entry.article.blocks" :terms="highlighted" />
                        </article>
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>
