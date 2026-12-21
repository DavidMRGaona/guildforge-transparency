<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import PortalSection from './PortalSection.vue';
import type { BoardEntry } from '../types/transparency';

/**
 * «Junta directiva»: the positions in force today, in the order the board set. The name is the one
 * written in the panel; it links to the profile only when the server sent an address (the person
 * looking may see that profile).
 */
const props = defineProps<{
    entries: BoardEntry[];
    updatedOn?: string;
}>();

const { t, locale } = useI18n();

const dayFormat = computed(
    () => new Intl.DateTimeFormat(locale.value, { dateStyle: 'long', timeZone: 'UTC' })
);

/** A calendar day, drawn as that day whatever the browser's zone is */
function dayOf(day: string): string {
    const parsed = new Date(`${day}T00:00:00Z`);

    return Number.isNaN(parsed.getTime()) ? day : dayFormat.value.format(parsed);
}

const rows = computed(() =>
    props.entries.map((entry) => ({ ...entry, since: dayOf(entry.startsOn) }))
);
</script>

<template>
    <PortalSection
        heading-id="transparency-board-title"
        :title="t('transparency.board.title')"
        :updated-on="updatedOn"
        data-testid="transparency-board"
    >
        <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" role="list">
            <li
                v-for="(entry, index) in rows"
                :key="index"
                class="rounded-md border border-default p-4"
                data-testid="transparency-board-entry"
            >
                <p class="text-sm font-medium text-base-secondary">{{ entry.position }}</p>
                <p class="mt-1 break-words text-lg font-semibold text-base-primary">
                    <a
                        v-if="entry.profileUrl"
                        :href="entry.profileUrl"
                        :aria-label="t('transparency.board.profile', { name: entry.name })"
                        class="rounded-sm text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface"
                        >{{ entry.name }}</a><template v-else>{{ entry.name }}</template>
                </p>
                <p class="mt-1 text-sm text-base-secondary">
                    {{ t('transparency.board.since', { date: entry.since }) }}
                </p>
            </li>
        </ul>
    </PortalSection>
</template>
