<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { codePoints } from '../utils/codePoints';

/**
 * A text of a form of the portal with its label, a line of help if it has one, how many characters are
 * left and the server's error, all announced with it. Counted in code points, as the server counts (a
 * native maxlength counts UTF-16 units), so nothing is cut while writing: the form is not sent while
 * it is too long.
 */
const props = defineProps<{
    /** Id of the field, unique in the page; its name is `name` */
    id: string;
    name: string;
    label: string;
    /** Help read before writing, under the label */
    hint?: string;
    /** It may be left empty: its label says so */
    optional?: boolean;
    limit: number;
    error?: string;
    disabled?: boolean;
    /** Several lines instead of one */
    multiline?: boolean;
}>();

const text = defineModel<string>({ required: true });

const { t } = useI18n();

const left = computed(() => props.limit - codePoints(text.value));
const countText = computed(() =>
    left.value < 0
        ? t('transparency.form.over', { count: -left.value }, -left.value)
        : t('transparency.form.left', { count: left.value }, left.value)
);
const over = computed(() => left.value < 0);
const describedBy = computed(() =>
    [props.hint && 'hint', 'count', props.error && 'error']
        .filter(Boolean)
        .map((part) => `${props.id}-${part}`)
        .join(' ')
);
</script>

<template>
    <div>
        <label :for="id" class="block text-sm font-medium text-base-primary">{{ label }}</label>
        <p v-if="hint" :id="`${id}-hint`" class="mt-0.5 text-sm text-base-secondary">
            {{ hint }}
        </p>
        <component
            :is="multiline ? 'textarea' : 'input'"
            :id="id"
            :value="text"
            :type="multiline ? undefined : 'text'"
            :rows="multiline ? 4 : undefined"
            :name="name"
            :required="!optional"
            :disabled="disabled"
            :aria-invalid="!!error || over"
            :aria-describedby="describedBy"
            class="mt-1 w-full rounded-md border bg-surface px-4 py-2 text-base-primary shadow-sm transition-colors placeholder-base-muted focus:outline-hidden focus:ring-2 disabled:cursor-not-allowed disabled:bg-muted disabled:text-base-muted"
            :class="[
                // One set or the other: together, the border and the ring take different colours
                error || over
                    ? 'border-error focus:border-error focus:ring-error'
                    : 'border-default focus:border-primary-500 focus:ring-primary-500',
                { 'resize-y': multiline },
            ]"
            @input="text = ($event.target as HTMLInputElement | HTMLTextAreaElement).value"
        />
        <p
            :id="`${id}-count`"
            class="mt-1 text-sm"
            :class="over ? 'text-error' : 'text-base-muted'"
        >
            {{ countText }}
        </p>
        <!-- Said once when it goes over, not again with every letter as the count would be -->
        <p :id="`${id}-too-long`" class="sr-only" role="status">
            {{ over ? t('transparency.form.tooLong') : '' }}
        </p>
        <p v-if="error" :id="`${id}-error`" class="mt-1 text-sm text-error" role="alert">
            {{ error }}
        </p>
    </div>
</template>
