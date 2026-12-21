<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { formatCalendarDay } from '../utils/calendarDay';

/**
 * «Actualizado el …»: the day of the last change to what the member sees in a block, worked out on
 * the server (a calendar day of the site's zone, never moved by the browser's).
 */
defineProps<{
    /** `YYYY-MM-DD` */
    day: string;
}>();

const { t, locale } = useI18n();
</script>

<template>
    <p class="text-sm text-base-muted" data-testid="transparency-block-updated">
        <time :datetime="day">{{
            t('transparency.portal.updatedOn', { date: formatCalendarDay(day, locale) })
        }}</time>
    </p>
</template>
