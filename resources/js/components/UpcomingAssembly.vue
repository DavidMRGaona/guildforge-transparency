<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AddToCalendarMenu from '@/components/calendar/AddToCalendarMenu.vue';
import { VENUE_TIMEZONE } from '@/utils/datetime';
import type { UpcomingAssembly } from '../types/transparency';

/**
 * «Próxima asamblea»: the next assembly still called, with its date and time in the site's zone
 * (whatever the browser's is), where it is held, its agenda, its notice when it is published and
 * the menu to add it to a calendar. Every text is drawn as text.
 */
const props = defineProps<{
    assembly: UpcomingAssembly;
}>();

const { t, locale } = useI18n();

const when = computed(() => {
    const instant = new Date(props.assembly.startsAt);
    if (Number.isNaN(instant.getTime())) {
        return props.assembly.startsAt;
    }

    return new Intl.DateTimeFormat(locale.value, {
        dateStyle: 'full',
        timeStyle: 'short',
        timeZone: VENUE_TIMEZONE,
    }).format(instant);
});

const linkClasses =
    'break-words rounded-sm font-medium text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface';
</script>

<template>
    <section
        aria-labelledby="transparency-assembly-title"
        class="rounded-lg bg-surface p-4 shadow-sm sm:p-6 dark:shadow-depth"
        data-testid="transparency-assembly"
    >
        <h2 id="transparency-assembly-title" class="text-xl font-semibold text-base-primary">
            {{ t('transparency.assembly.title') }}
        </h2>
        <p class="mt-1 text-lg font-medium text-base-primary">{{ props.assembly.title }}</p>

        <dl class="mt-4 grid gap-3 sm:grid-cols-[auto_1fr] sm:gap-x-6">
            <dt class="text-sm font-medium text-base-secondary">
                {{ t('transparency.assembly.when') }}
            </dt>
            <dd class="text-base-primary first-letter:uppercase">
                <time :datetime="props.assembly.startsAt" data-testid="transparency-assembly-when">
                    {{ when }}
                </time>
            </dd>

            <template v-if="props.assembly.place">
                <dt class="text-sm font-medium text-base-secondary">
                    {{ t('transparency.assembly.place') }}
                </dt>
                <dd class="break-words text-base-primary" data-testid="transparency-assembly-place">
                    {{ props.assembly.place }}
                </dd>
            </template>

            <template v-if="props.assembly.onlineUrl">
                <dt class="text-sm font-medium text-base-secondary">
                    {{ t('transparency.assembly.online') }}
                </dt>
                <dd>
                    <a
                        :href="props.assembly.onlineUrl"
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
            </template>
        </dl>

        <h3 class="mt-6 text-base font-semibold text-base-primary">
            {{ t('transparency.assembly.agenda') }}
        </h3>
        <ol
            class="mt-2 list-decimal space-y-1 pl-6 text-base-secondary"
            data-testid="transparency-assembly-agenda"
        >
            <li v-for="(item, index) in props.assembly.agenda" :key="index" class="break-words">
                {{ item }}
            </li>
        </ol>

        <div class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-3">
            <a
                v-if="props.assembly.notice"
                :href="props.assembly.notice.url"
                :class="linkClasses"
                data-testid="transparency-assembly-notice"
                >{{ t('transparency.assembly.notice', { title: props.assembly.notice.title }) }}</a
            >
            <AddToCalendarMenu :links="props.assembly.calendarLinks" />
        </div>
    </section>
</template>
