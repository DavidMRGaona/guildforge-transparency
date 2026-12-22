<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import AddToCalendarMenu from '@/components/calendar/AddToCalendarMenu.vue';
import { buttonClasses } from '@/utils/buttonClasses';
import PortalSection from './PortalSection.vue';
import { formatAssemblyDate, formatSecondCall } from '../utils/assemblyDate';
import { formatCalendarDay } from '../utils/calendarDay';
import type { UpcomingAssembly } from '../types/transparency';

/**
 * «Próxima asamblea»: the assemblies of the next day with one still called (usually one, sometimes
 * an ordinary one and an extraordinary one right after), in the order they are held. Each with its
 * date and time in the site's zone (whatever the browser's is), its second call when it has one,
 * where it is held, its agenda, its notice when it is published and the menu to add it to a calendar. What is needed to attend goes
 * together in a box: before the agenda, and beside it from `lg` on. Every text is drawn as text.
 */
const props = defineProps<{
    assemblies: UpcomingAssembly[];
    updatedOn?: string;
}>();

const { t, locale } = useI18n();

const linkClasses =
    'break-words rounded-sm font-medium text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface';

/** The same button as the calendar's beside it */
const noticeClasses = buttonClasses({ variant: 'outline', block: true });
</script>

<template>
    <PortalSection
        heading-id="transparency-assembly-title"
        :title="t('transparency.assembly.title', props.assemblies.length)"
        :updated-on="updatedOn"
        data-testid="transparency-assembly"
    >
        <article
            v-for="(assembly, position) in props.assemblies"
            :key="assembly.id"
            :aria-labelledby="`transparency-assembly-${assembly.id}`"
            class="mt-4 lg:grid lg:grid-cols-[minmax(0,1fr)_20rem] lg:grid-rows-[auto_1fr] lg:gap-x-8"
            :class="{ 'border-t border-default pt-4': position > 0 }"
            data-testid="transparency-assembly-item"
        >
            <h3
                :id="`transparency-assembly-${assembly.id}`"
                class="text-lg font-medium text-base-primary"
            >
                {{ assembly.title }}
            </h3>

            <!-- Facts, then actions: side by side on a tablet, one under the other otherwise -->
            <div
                class="rounded-md border border-default p-4 max-lg:mt-3 sm:max-lg:grid sm:max-lg:grid-cols-[minmax(0,1fr)_16rem] sm:max-lg:gap-x-6 lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:self-start"
                data-testid="transparency-assembly-box"
            >
                <dl class="space-y-3">
                    <div>
                        <dt class="text-sm font-medium text-base-secondary">
                            {{ t('transparency.assembly.when') }}
                        </dt>
                        <dd class="mt-0.5 text-base-primary first-letter:uppercase">
                            <time
                                :datetime="assembly.startsAt"
                                data-testid="transparency-assembly-when"
                            >
                                {{ formatAssemblyDate(assembly.startsAt, locale) }}
                            </time>
                        </dd>
                    </div>

                    <div v-if="assembly.secondCallAt">
                        <dt class="text-sm font-medium text-base-secondary">
                            {{ t('transparency.assembly.secondCall') }}
                        </dt>
                        <dd class="mt-0.5 text-base-primary first-letter:uppercase">
                            <time
                                :datetime="assembly.secondCallAt"
                                data-testid="transparency-assembly-second-call"
                            >
                                {{
                                    formatSecondCall(
                                        assembly.secondCallAt,
                                        assembly.startsAt,
                                        locale
                                    )
                                }}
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

                    <div v-if="assembly.onlineUrl">
                        <dt class="text-sm font-medium text-base-secondary">
                            {{ t('transparency.assembly.online') }}
                        </dt>
                        <dd class="mt-0.5">
                            <a
                                :href="assembly.onlineUrl"
                                target="_blank"
                                rel="noopener noreferrer nofollow"
                                :class="linkClasses"
                                data-testid="transparency-assembly-online"
                                >{{ t('transparency.assembly.join')
                                }}<span class="sr-only">
                                    ({{ t('transparency.assembly.opensInNewTab') }})</span
                                ></a
                            >
                        </dd>
                    </div>
                </dl>

                <div class="space-y-2 max-sm:mt-4 lg:mt-4">
                    <AddToCalendarMenu :links="assembly.calendarLinks" size="md" block />
                    <!-- A file: a plain link, drawn as a button -->
                    <a
                        v-if="assembly.notice"
                        :href="assembly.notice.url"
                        :class="noticeClasses"
                        data-testid="transparency-assembly-notice"
                        >{{ t('transparency.assembly.notice')
                        }}<span class="sr-only">
                            ({{ assembly.title }},
                            {{ formatCalendarDay(assembly.startsAt.slice(0, 10), locale) }})</span
                        ></a
                    >
                </div>
            </div>

            <div class="min-w-0 max-lg:mt-5 lg:mt-3">
                <h4 class="text-base font-semibold text-base-primary">
                    {{ t('transparency.assembly.agenda') }}
                </h4>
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
    </PortalSection>
</template>
