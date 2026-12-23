<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useAuth } from '@/composables/useAuth';
import { buttonClasses } from '@/utils/buttonClasses';
import PortalSection from './PortalSection.vue';
import type { MembersOnly } from '../types/transparency';

/**
 * «Solo para socios», under what anybody reads: the parts of the portal members have besides, each
 * with what it is for, and how to get in. The server sends their names alone, never what they hold
 * nor whether they hold anything.
 */
const props = defineProps<{
    membersOnly: MembersOnly;
}>();

const { t } = useI18n();
const { authSettings } = useAuth();

/** Signing in can be turned off for the whole site: then nobody is asked to, nor given a button */
const cannotSignIn = computed<boolean>(
    () => props.membersOnly.reader === 'visitor' && !authSettings.value.loginEnabled
);
const wayIn = computed<string | null>(() => (cannotSignIn.value ? null : props.membersOnly.url));
const how = computed<string>(() => (cannotSignIn.value ? 'noSignIn' : props.membersOnly.reader));
</script>

<template>
    <PortalSection
        heading-id="transparency-members-only-title"
        :title="t('transparency.membersOnlyParts.title')"
        :intro="t('transparency.membersOnlyParts.intro')"
        data-testid="transparency-members-only-parts"
    >
        <ul class="mt-4 grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3" role="list">
            <li v-for="part in membersOnly.parts" :key="part" class="min-w-0">
                <h3 class="font-medium text-base-primary">
                    {{ t(`transparency.membersOnlyParts.parts.${part}.name`) }}
                </h3>
                <p class="mt-0.5 text-sm text-base-secondary">
                    {{ t(`transparency.membersOnlyParts.parts.${part}.about`) }}
                </p>
            </li>
        </ul>

        <div
            class="mt-6 flex flex-col items-start gap-3 rounded-md bg-muted p-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <p class="text-base-primary" data-testid="transparency-members-only-how">
                {{ t(`transparency.membersOnlyParts.how.${how}`) }}
            </p>
            <Link v-if="wayIn" :href="wayIn" :class="['shrink-0', buttonClasses()]">
                {{ t(`transparency.membersOnlyParts.enter.${membersOnly.reader}`) }}
            </Link>
        </div>
    </PortalSection>
</template>
