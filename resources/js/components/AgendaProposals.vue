<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import BoardForm from './BoardForm.vue';
import CountedField from './CountedField.vue';
import OwnList from './OwnList.vue';
import PortalSection from './PortalSection.vue';
import { formatCalendarDay } from '../utils/calendarDay';
import { codePoints } from '../utils/codePoints';
import { lastKnown } from '../utils/lastKnown';
import type {
    AgendaProposal,
    AgendaProposalAssembly,
    AgendaProposalLimits,
    AgendaProposalStatus,
    OwnListPage,
    SentItem,
} from '../types/transparency';

/**
 * «Proponer un punto para el orden del día»: the member suggests an item to the board, told which
 * assembly it would be for, and reads below only their own with the board's written answer. It says
 * it is a suggestion and leads to the statutes, which are what sets the procedure. Nothing is drawn
 * while they are not taken, but for the ones already sent and a form somebody is writing.
 */
const props = defineProps<{
    /** Missing, or with none, when the member never sent any */
    proposals?: OwnListPage<AgendaProposal>;
    /** Without them none is taken now: only the ones already sent are shown */
    limits?: AgendaProposalLimits;
    url?: string;
    /** The next assembly called, whether or not it still takes them; null with none */
    assembly?: AgendaProposalAssembly | null;
    /** Only with a version of the statutes in force */
    statutesUrl?: string | null;
    updatedOn?: string;
}>();

const { t, locale } = useI18n();

const taken = computed(() => props.limits !== undefined && props.url !== undefined);
const open = ref(false);
const kept = lastKnown(() => props.limits);
const form = useForm({ point: '', reason: '' });

const tones: Record<AgendaProposalStatus, 'waiting' | 'yes' | 'no'> = {
    pending: 'waiting',
    accepted: 'yes',
    rejected: 'no',
};

/** Which assembly a proposal sent now is for, and until when */
const destination = computed(() => {
    const next = props.assembly;

    if (!next) {
        return t('transparency.proposals.forComing');
    }

    const named = { assembly: next.name, date: formatCalendarDay(next.day, locale.value) };

    if (next.until === null) {
        return t('transparency.proposals.forNext', named);
    }

    if (next.open && next.until === next.day) {
        return t('transparency.proposals.forNextUntilStart', named);
    }

    return t(next.open ? 'transparency.proposals.forNextUntil' : 'transparency.proposals.tooLate', {
        ...named,
        until: formatCalendarDay(next.until, locale.value),
    });
});

const tooLong = computed(
    () =>
        codePoints(form.point) > (kept.value?.point ?? 0) ||
        codePoints(form.reason) > (kept.value?.reason ?? 0)
);

/** The day it was sent and, when it is told, the assembly it was for */
function sentWords(proposal: AgendaProposal): string {
    const date = formatCalendarDay(proposal.createdOn, locale.value);

    if (proposal.assembly === null) {
        return t(
            proposal.forComing
                ? 'transparency.proposals.sentForComing'
                : 'transparency.lists.sentOn',
            { date }
        );
    }

    return t(
        proposal.assembly.calledOff
            ? 'transparency.proposals.sentForCalledOff'
            : 'transparency.proposals.sentFor',
        {
            date,
            assembly: proposal.assembly.name,
            day: formatCalendarDay(proposal.assembly.day, locale.value),
        }
    );
}

const items = computed<SentItem[]>(() =>
    (props.proposals?.items ?? []).map((proposal) => ({
        id: proposal.id,
        title: proposal.point,
        text: proposal.reason,
        sent: sentWords(proposal),
        answered:
            proposal.answeredOn === null
                ? null
                : t('transparency.lists.answeredOn', {
                      date: formatCalendarDay(proposal.answeredOn, locale.value),
                  }),
        status: t(`transparency.proposals.statuses.${proposal.status}`),
        tone: tones[proposal.status],
        response: proposal.response,
    }))
);
</script>

<template>
    <PortalSection
        v-if="taken || open || items.length > 0"
        heading-id="transparency-proposals-title"
        :title="
            t(taken || open ? 'transparency.proposals.title' : 'transparency.proposals.mineTitle')
        "
        :intro="
            taken || !open
                ? t(taken ? 'transparency.proposals.intro' : 'transparency.proposals.closed')
                : undefined
        "
        :updated-on="updatedOn"
        guide="transparency.site.agenda-proposals"
        data-testid="transparency-proposals"
    >
        <template v-if="taken">
            <p class="mt-4 text-base text-base-primary" data-testid="transparency-proposal-for">
                {{ destination }}
            </p>
            <p class="mt-2 text-sm text-base-secondary">
                {{ t('transparency.proposals.suggestion') }}
                <Link
                    v-if="statutesUrl"
                    :href="statutesUrl"
                    class="rounded-sm font-medium text-[var(--color-primary-link)] underline underline-offset-2 hover:text-base-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-surface"
                    data-testid="transparency-proposal-statutes"
                    >{{ t('transparency.rules.block.read.statutes') }}</Link
                >
            </p>
        </template>

        <BoardForm
            v-if="taken || open"
            v-model:open="open"
            :form="form"
            :url="taken ? url : undefined"
            :too-long="tooLong"
            :open-label="t('transparency.proposals.open')"
            :send-label="t('transparency.proposals.send')"
            :refused-text="t('transparency.proposals.refused')"
            testid="transparency-proposal"
        >
            <CountedField
                id="proposal-point"
                v-model="form.point"
                name="point"
                :label="t('transparency.proposals.point')"
                :limit="kept?.point ?? 0"
                :error="form.errors.point"
                :disabled="form.processing"
            />
            <CountedField
                id="proposal-reason"
                v-model="form.reason"
                name="reason"
                :label="t('transparency.proposals.reason')"
                :limit="kept?.reason ?? 0"
                :error="form.errors.reason"
                :disabled="form.processing"
                multiline
            />
        </BoardForm>

        <div v-if="items.length > 0" :class="taken || open ? 'mt-8' : 'mt-4'">
            <h3 v-if="taken || open" class="text-lg font-semibold text-base-primary">
                {{ t('transparency.proposals.mine') }}
            </h3>
            <OwnList
                class="mt-3"
                :items="items"
                :page="proposals?.page ?? 1"
                :pages="proposals?.pages ?? 1"
                prop="agendaProposals"
                parameter="propuestas"
                :pages-label="t('transparency.proposals.pages')"
                :sending="form.processing"
                testid="transparency-proposal"
            />
        </div>
    </PortalSection>
</template>
