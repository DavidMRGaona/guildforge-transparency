<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { buttonClasses } from '@/utils/buttonClasses';
import { formatAssemblyDate, formatSecondCall } from '../utils/assemblyDate';
import { assemblyAnchor } from '../utils/assemblyAnchor';
import { formatCalendarDay } from '../utils/calendarDay';
import type { AssemblyBasics } from '../types/transparency';

/**
 * One assembly, coming or held: its title, a box with when and where it is, what the slot adds (the
 * calendar or the minutes) and its notice, and its agenda. The box goes before the agenda, and
 * beside it from `lg` on; without an agenda it takes the whole width instead of staying alone on
 * the right. The page is always read, and the focus moves, in that order. It is named by its title
 * and its date, since most share the title. Every text is drawn as text.
 */
const props = withDefaults(
    defineProps<{
        assembly: AssemblyBasics;
        /** When it starts or started, ISO 8601 with the offset of the site's zone */
        at: string;
        secondCallAt?: string | null;
        onlineUrl?: string | null;
        /** Heading level of its title; its parts take the next one */
        level?: 3 | 4;
    }>(),
    { secondCallAt: null, onlineUrl: null, level: 3 }
);

const { t, locale } = useI18n();

const titleId = computed(() => assemblyAnchor(props.assembly.id));
const whenId = computed(() => `${titleId.value}-when`);
const titleTag = computed(() => `h${props.level}`);
const partTag = computed(() => `h${props.level + 1}`);
const hasAgenda = computed(() => props.assembly.agenda.length > 0);

const noticeClasses = buttonClasses({ variant: 'outline', block: true });
</script>

<template>
    <article
        :aria-labelledby="`${titleId} ${whenId}`"
        :class="{
            'lg:grid lg:grid-cols-[minmax(0,1fr)_20rem] lg:grid-rows-[auto_1fr] lg:gap-x-8':
                hasAgenda,
        }"
    >
        <component
            :is="titleTag"
            :id="titleId"
            class="min-w-0 scroll-mt-24 break-words text-lg font-medium text-base-primary"
        >
            {{ assembly.title }}
        </component>

        <!-- Facts, then the rest: side by side where the box is wide, one under the other otherwise -->
        <div
            class="rounded-md border border-default p-4"
            :class="
                hasAgenda
                    ? 'max-lg:mt-3 sm:max-lg:grid sm:max-lg:grid-cols-[minmax(0,1fr)_16rem] sm:max-lg:gap-x-6 lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:self-start'
                    : 'mt-3 sm:grid sm:grid-cols-[minmax(0,1fr)_16rem] sm:gap-x-6 lg:grid-cols-[minmax(0,1fr)_18rem]'
            "
            data-testid="transparency-assembly-box"
        >
            <dl class="space-y-3">
                <div>
                    <dt class="text-sm font-medium text-base-secondary">
                        {{ t('transparency.assembly.when') }}
                    </dt>
                    <dd class="mt-0.5 text-base-primary first-letter:uppercase">
                        <time :id="whenId" :datetime="at" data-testid="transparency-assembly-when">
                            {{ formatAssemblyDate(at, locale) }}
                        </time>
                    </dd>
                </div>

                <div v-if="secondCallAt">
                    <dt class="text-sm font-medium text-base-secondary">
                        {{ t('transparency.assembly.secondCall') }}
                    </dt>
                    <dd class="mt-0.5 text-base-primary first-letter:uppercase">
                        <time
                            :datetime="secondCallAt"
                            data-testid="transparency-assembly-second-call"
                        >
                            {{ formatSecondCall(secondCallAt, at, locale) }}
                        </time>
                    </dd>
                </div>

                <div v-if="assembly.place">
                    <dt class="text-sm font-medium text-base-secondary">
                        {{ t('transparency.assembly.place') }}
                    </dt>
                    <dd
                        class="mt-0.5 break-words text-base-primary"
                        data-testid="transparency-assembly-place"
                    >
                        {{ assembly.place }}
                    </dd>
                </div>

                <div v-if="onlineUrl">
                    <dt class="text-sm font-medium text-base-secondary">
                        {{ t('transparency.assembly.online') }}
                    </dt>
                    <dd class="mt-0.5">
                        <a
                            :href="onlineUrl"
                            target="_blank"
                            rel="noopener noreferrer nofollow"
                            class="break-words rounded-sm font-medium text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface"
                            data-testid="transparency-assembly-online"
                            >{{ t('transparency.assembly.join')
                            }}<span class="sr-only">
                                ({{ t('transparency.assembly.opensInNewTab') }})</span
                            ></a
                        >
                    </dd>
                </div>
            </dl>

            <div class="min-w-0 space-y-2 max-sm:mt-4" :class="{ 'lg:mt-4': hasAgenda }">
                <slot :part-tag="partTag" />
                <!-- A file: a plain link, drawn as a button -->
                <a
                    v-if="assembly.notice"
                    :href="assembly.notice.url"
                    :class="noticeClasses"
                    data-testid="transparency-assembly-notice"
                    >{{ t('transparency.assembly.notice')
                    }}<span class="sr-only">
                        ({{ assembly.title }},
                        {{ formatCalendarDay(at.slice(0, 10), locale) }})</span
                    ></a
                >
            </div>
        </div>

        <div v-if="hasAgenda" class="min-w-0 max-lg:mt-5 lg:mt-3">
            <component :is="partTag" class="text-base font-semibold text-base-primary">
                {{ t('transparency.assembly.agenda') }}
            </component>
            <ol
                class="mt-2 list-decimal space-y-1 pl-6 text-base-secondary"
                data-testid="transparency-assembly-agenda"
            >
                <li v-for="(item, index) in assembly.agenda" :key="index" class="break-words">
                    {{ item }}
                </li>
            </ol>
        </div>
    </article>
</template>
