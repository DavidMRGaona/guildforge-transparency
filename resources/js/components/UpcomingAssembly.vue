<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import AddToCalendarMenu from '@/components/calendar/AddToCalendarMenu.vue';
import AssemblyCard from './AssemblyCard.vue';
import PortalSection from './PortalSection.vue';
import type { UpcomingAssembly } from '../types/transparency';

/**
 * «Próxima asamblea»: the assemblies of the next day with one still called (usually one, sometimes
 * an ordinary one and an extraordinary one right after), in the order they are held. Each with its
 * date and time in the site's zone (whatever the browser's is), its second call when it has one,
 * where it is held, its agenda, its notice when it is published and the menu to add it to a
 * calendar.
 */
defineProps<{
    assemblies: UpcomingAssembly[];
    updatedOn?: string;
}>();

const { t } = useI18n();
</script>

<template>
    <PortalSection
        heading-id="transparency-assembly-title"
        :title="t('transparency.assembly.title', assemblies.length)"
        :updated-on="updatedOn"
        data-testid="transparency-assembly"
    >
        <AssemblyCard
            v-for="(assembly, position) in assemblies"
            :key="assembly.id"
            :assembly="assembly"
            :at="assembly.startsAt"
            :second-call-at="assembly.secondCallAt"
            :online-url="assembly.onlineUrl"
            class="mt-4"
            :class="{ 'border-t border-default pt-4': position > 0 }"
            data-testid="transparency-assembly-item"
        >
            <AddToCalendarMenu :links="assembly.calendarLinks" size="md" block />
        </AssemblyCard>
    </PortalSection>
</template>
