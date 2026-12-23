<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useAuth } from '@/composables/useAuth';
import { buttonClasses } from '@/utils/buttonClasses';
import type { MembersOnly } from '../types/transparency';

/**
 * One strip under what anybody reads: that members can see more, and how to get in. The server
 * sends two names at most and whether there are others, never what they hold nor whether they hold
 * anything.
 */
const props = defineProps<{
    membersOnly: MembersOnly;
}>();

const { t } = useI18n();
const { authSettings } = useAuth();

const sentence = computed<string>(() => {
    const [first, second] = props.membersOnly.parts.map((part) =>
        t(`transparency.membersOnlyParts.parts.${part}`)
    );

    if (second === undefined) {
        return t('transparency.membersOnlyParts.one', { first });
    }

    return t(`transparency.membersOnlyParts.${props.membersOnly.more ? 'more' : 'two'}`, {
        first,
        second,
    });
});

/** Signing in can be turned off for the whole site: then nobody is given a button for it */
const wayIn = computed<string | null>(() =>
    props.membersOnly.reader === 'visitor' && !authSettings.value.loginEnabled
        ? null
        : props.membersOnly.url
);
</script>

<template>
    <div
        class="flex flex-col items-start gap-3 rounded-lg bg-surface p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:gap-6 sm:px-6 dark:shadow-depth"
        data-testid="transparency-members-only-parts"
    >
        <p class="min-w-0 text-base-secondary">
            {{ sentence }}
            <template v-if="membersOnly.reader === 'unverified'">
                {{ t('transparency.membersOnlyParts.verify') }}
            </template>
        </p>
        <Link v-if="wayIn" :href="wayIn" :class="['shrink-0', buttonClasses()]">
            {{ t(`transparency.membersOnlyParts.enter.${membersOnly.reader}`) }}
        </Link>
    </div>
</template>
