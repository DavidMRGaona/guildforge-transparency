<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AddToCalendarMenu from '@/components/calendar/AddToCalendarMenu.vue';
import { VENUE_TIMEZONE } from '@/utils/datetime';
import PortalSection from './PortalSection.vue';
import type { UpcomingAssembly } from '../types/transparency';

/**
 * «Próxima asamblea»: the assemblies of the next day with one still called (usually one, sometimes
 * an ordinary one and an extraordinary one right after), in the order they are held. Each with its
 * date and time in the site's zone (whatever the browser's is), where it is held, its agenda, its
 * notice when it is published and the menu to add it to a calendar. Every text is drawn as text.
 */
const props = defineProps<{
    assemblies: UpcomingAssembly[];
    updatedOn?: string;
}>();

const { t, locale } = useI18n();

const formatter = computed(
    () =>
        new Intl.DateTimeFormat(locale.value, {
            dateStyle: 'full',
            timeStyle: 'short',
            timeZone: VENUE_TIMEZONE,
        })
);

function whenOf(assembly: UpcomingAssembly): string {
    const instant = new Date(assembly.startsAt);

    return Number.isNaN(instant.getTime()) ? assembly.startsAt : formatter.value.format(instant);
}

const linkClasses =
    'break-words rounded-sm font-medium text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface';
</script>

<template>
    <PortalSection
        heading-id="transparency-assembly-title"
        :title="t('transparency.assembly.title', props.assemblies.length)"
        :updated-on="updatedOn"
        data-testid="transparency-assembly"
    >
        <article
            v-for="assembly in props.assemblies"
            :key="assembly.id"
            class="mt-4 border-t border-default pt-4 first-of-type:border-t-0 first-of-type:pt-0"
            data-testid="transparency-assembly-item"
        >
            <h3 class="text-lg font-medium text-base-primary">{{ assembly.title }}</h3>

            <dl class="mt-3 space-y-3 sm:space-y-2">
                <div class="sm:grid sm:grid-cols-[7rem_1fr] sm:items-baseline sm:gap-x-4">
                    <dt class="text-sm font-medium text-base-secondary">
                        {{ t('transparency.assembly.when') }}
                    </dt>
                    <dd class="text-base-primary first-letter:uppercase">
                        <time
                            :datetime="assembly.startsAt"
                            data-testid="transparency-assembly-when"
                        >
                            {{ whenOf(assembly) }}
                        </time>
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
                        data-testid="transparency-assembly-place"
                    >
                        {{ assembly.place }}
                    </dd>
                </div>

                <div
                    v-if="assembly.onlineUrl"
                    class="sm:grid sm:grid-cols-[7rem_1fr] sm:items-baseline sm:gap-x-4"
                >
                    <dt class="text-sm font-medium text-base-secondary">
                        {{ t('transparency.assembly.online') }}
                    </dt>
                    <dd>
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

            <h4 class="mt-5 text-base font-semibold text-base-primary">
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

            <div class="mt-5 flex flex-wrap items-center gap-x-6 gap-y-3">
                <a
                    v-if="assembly.notice"
                    :href="assembly.notice.url"
                    :class="linkClasses"
                    data-testid="transparency-assembly-notice"
                    >{{ t('transparency.assembly.notice', { title: assembly.notice.title }) }}</a
                >
                <AddToCalendarMenu :links="assembly.calendarLinks" />
            </div>
        </article>
    </PortalSection>
</template>
