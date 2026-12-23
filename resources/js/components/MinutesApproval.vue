<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { formatCalendarDay } from '../utils/calendarDay';
import type { MinutesApproval } from '../types/transparency';

/** Where minutes stand: «Pendiente de aprobación» or «Aprobada el 1 de marzo de 2027» */
const props = defineProps<{ approval: MinutesApproval }>();

const { t, locale } = useI18n();

const label = computed(() =>
    props.approval.status === 'approved' && props.approval.approvedOn !== null
        ? t('transparency.documents.approved', {
              date: formatCalendarDay(props.approval.approvedOn, locale.value),
          })
        : t('transparency.documents.pending')
);
</script>

<template>
    <!-- Not `rounded-full`: the same on one line, and still a neat corner when it takes two -->
    <span
        class="inline-flex rounded-xl px-2 py-0.5 text-xs font-medium text-base-primary"
        :class="approval.status === 'approved' ? 'bg-success-bg' : 'bg-warning-bg'"
        >{{ label }}</span
    >
</template>
