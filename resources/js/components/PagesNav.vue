<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { buttonClasses } from '@/utils/buttonClasses';

/**
 * The buttons that turn the pages of a list, with which one it is between them.
 */
withDefaults(
    defineProps<{
        page: number;
        pages: number;
        /** Names them apart from those of another list */
        label: string;
        /** Prefix of the test ids of its parts */
        testid: string;
        /** Whether it announces the page by itself; not where something else does */
        announces?: boolean;
    }>(),
    { announces: true }
);

const emit = defineEmits<{ turn: [to: number] }>();

const { t } = useI18n();

const turnClasses = buttonClasses({ variant: 'outline', size: 'sm' });
</script>

<template>
    <nav :aria-label="label" class="mt-3 flex items-center justify-between gap-2">
        <!-- Never `disabled`: the browser would take the focus away from the one pressed -->
        <button
            type="button"
            :class="[turnClasses, { 'cursor-not-allowed opacity-50': page <= 1 }]"
            :aria-disabled="page <= 1"
            :data-testid="`${testid}-previous`"
            @click="emit('turn', page - 1)"
        >
            {{ t('transparency.lists.previous') }}
        </button>
        <p :role="announces ? 'status' : undefined" class="text-center text-sm text-base-secondary">
            {{ t('transparency.lists.current', { page, pages }) }}
        </p>
        <button
            type="button"
            :class="[turnClasses, { 'cursor-not-allowed opacity-50': page >= pages }]"
            :aria-disabled="page >= pages"
            :data-testid="`${testid}-next`"
            @click="emit('turn', page + 1)"
        >
            {{ t('transparency.lists.next') }}
        </button>
    </nav>
</template>
