<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import LinkedText from './LinkedText.vue';
import PortalSection from './PortalSection.vue';
import { formatCalendarDay } from '../utils/calendarDay';
import type { AssociationFacts } from '../types/transparency';

/**
 * «Datos de la asociación»: who the association is, only the facts somebody wrote. Texts are drawn
 * as text; the addresses in the purposes were cut into links by the server.
 */
const props = defineProps<{
    facts: AssociationFacts;
    updatedOn?: string;
}>();

const { t, locale } = useI18n();

const rows = computed(() => {
    const { facts } = props;
    const known: [string, string | null][] = [
        ['name', facts.name],
        ['taxId', facts.taxId],
        ['registry', facts.registry],
        ['address', facts.address],
        [
            'foundedOn',
            facts.foundedOn === null ? null : formatCalendarDay(facts.foundedOn, locale.value),
        ],
        ['scope', facts.scope],
        [
            'boardPay',
            facts.boardPay === null ? null : t(`transparency.association.pay.${facts.boardPay}`),
        ],
    ];

    return known.filter((row): row is [string, string] => row[1] !== null);
});
</script>

<template>
    <PortalSection
        heading-id="transparency-association-title"
        :title="t('transparency.association.title')"
        :updated-on="updatedOn"
        data-testid="transparency-association"
    >
        <dl class="mt-4 grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
            <div v-for="[key, value] in rows" :key="key" class="min-w-0">
                <dt class="text-sm font-medium text-base-secondary">
                    {{ t(`transparency.association.${key}`) }}
                </dt>
                <dd class="mt-0.5 break-words text-base text-base-primary">{{ value }}</dd>
            </div>

            <div v-if="facts.purposes.length > 0" class="min-w-0 sm:col-span-full">
                <dt class="text-sm font-medium text-base-secondary">
                    {{ t('transparency.association.purposes') }}
                </dt>
                <dd class="mt-0.5 max-w-3xl">
                    <LinkedText
                        :lines="facts.purposes"
                        class="break-words text-base leading-relaxed text-base-primary"
                    />
                </dd>
            </div>
        </dl>
    </PortalSection>
</template>
