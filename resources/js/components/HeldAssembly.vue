<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import MinutesApproval from './MinutesApproval.vue';
import { formatAssemblyDate } from '../utils/assemblyDate';
import { formatCalendarDay } from '../utils/calendarDay';
import { formatFileSize } from '../utils/fileSize';
import type { AssemblyMinutes, HeldAssembly } from '../types/transparency';

/**
 * One assembly already held: when and where, its minutes, its agenda and its notice. Without
 * published minutes it only says they are not available yet, since the server tells nothing else.
 * Files are plain links to the site's own download route. Every text is drawn as text.
 */
const props = defineProps<{
    assembly: HeldAssembly;
    /** Heading level of its title; its parts take the next one */
    level: 3 | 4;
}>();

const { t, locale } = useI18n();

const titleTag = computed(() => `h${props.level}`);
const partTag = computed(() => `h${props.level + 1}`);

function fileLabel(minutes: AssemblyMinutes): string {
    return t('transparency.documents.file', {
        kind: minutes.kind,
        size: formatFileSize(minutes.bytes, locale.value),
    });
}

const linkClasses =
    'break-words rounded-sm font-medium text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface';
</script>

<template>
    <article data-testid="transparency-held-assembly">
        <component :is="titleTag" class="text-lg font-medium text-base-primary">
            {{ assembly.title }}
        </component>

        <dl class="mt-3 space-y-3">
            <div class="sm:grid sm:grid-cols-[7rem_1fr] sm:items-baseline sm:gap-x-4">
                <dt class="text-sm font-medium text-base-secondary">
                    {{ t('transparency.assembly.when') }}
                </dt>
                <dd class="text-base-primary first-letter:uppercase">
                    <time :datetime="assembly.heldAt" data-testid="transparency-held-when">{{
                        formatAssemblyDate(assembly.heldAt, locale)
                    }}</time>
                </dd>
            </div>

            <div
                v-if="assembly.place"
                class="sm:grid sm:grid-cols-[7rem_1fr] sm:items-baseline sm:gap-x-4"
            >
                <dt class="text-sm font-medium text-base-secondary">
                    {{ t('transparency.assembly.place') }}
                </dt>
                <dd
                    class="min-w-0 break-words text-base-primary"
                    data-testid="transparency-held-place"
                >
                    {{ assembly.place }}
                </dd>
            </div>
        </dl>

        <component :is="partTag" class="mt-5 text-base font-semibold text-base-primary">
            {{ t('transparency.heldAssemblies.minutes', assembly.minutes.length) }}
        </component>
        <p
            v-if="assembly.minutes.length === 0"
            class="mt-2 text-base-secondary"
            data-testid="transparency-held-no-minutes"
        >
            {{ t('transparency.heldAssemblies.noMinutes') }}
        </p>
        <ul v-else class="mt-2 space-y-2" role="list">
            <li
                v-for="minutes in assembly.minutes"
                :key="minutes.id"
                class="flex flex-wrap items-baseline gap-x-3 gap-y-1"
                data-testid="transparency-held-minutes"
            >
                <a :href="minutes.url" class="min-w-0" :class="linkClasses">{{ minutes.title }}</a>
                <span class="text-sm text-base-muted">{{ fileLabel(minutes) }}</span>
                <MinutesApproval v-if="minutes.approval" :approval="minutes.approval" />
            </li>
        </ul>

        <template v-if="assembly.agenda.length > 0">
            <component :is="partTag" class="mt-5 text-base font-semibold text-base-primary">
                {{ t('transparency.assembly.agenda') }}
            </component>
            <ol
                class="mt-2 list-decimal space-y-1 pl-6 text-base-secondary"
                data-testid="transparency-held-agenda"
            >
                <li v-for="(item, index) in assembly.agenda" :key="index" class="break-words">
                    {{ item }}
                </li>
            </ol>
        </template>

        <p v-if="assembly.notice" class="mt-5">
            <a
                :href="assembly.notice.url"
                :class="linkClasses"
                data-testid="transparency-held-notice"
                >{{ t('transparency.assembly.notice')
                }}<span class="sr-only">
                    ({{ assembly.title }},
                    {{ formatCalendarDay(assembly.heldAt.slice(0, 10), locale) }})</span
                ></a
            >
        </p>
    </article>
</template>
