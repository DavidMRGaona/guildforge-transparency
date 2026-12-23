<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import AnsweredItem from './AnsweredItem.vue';
import PagesNav from './PagesNav.vue';
import { useListRequest } from '../composables/useListRequest';
import type { SentItem } from '../types/transparency';

/**
 * What the member sent to the board, a page at a time: the server cuts the pages, so the list never
 * grows. Turning one asks for this list alone and leaves everything else as it was, a form being
 * written included; the address says which page it is, so it is still there after a reload or an
 * error of the form. The focus stays on the button pressed and the buttons on the same place of the
 * screen, whatever the length of the new page, and which page it is is announced.
 */
const props = defineProps<{
    items: SentItem[];
    page: number;
    pages: number;
    /** Prop of the page it travels in */
    prop: 'documentRequests' | 'agendaProposals';
    /** What its page is called in the address the server is asked at */
    parameter: 'solicitudes' | 'propuestas';
    /** Names its buttons apart from those of another list */
    pagesLabel: string;
    /** The form of the block is on its way to the server */
    sending?: boolean;
    /** Prefix of the test ids of its parts */
    testid: string;
}>();

const { t } = useI18n();

const nav = ref<InstanceType<typeof PagesNav> | null>(null);
// A form being written would be lost with a reload: it is only said that one is needed
const { asking: turning, failure, start, giveUp } = useListRequest();

function turn(to: number): void {
    if (turning.value || props.sending || to < 1 || to > props.pages) {
        return;
    }

    router.reload({
        only: [props.prop],
        data: { [props.parameter]: to },
        replace: true,
        ...start(),
    });
}

function top(): number | undefined {
    const element: unknown = nav.value?.$el;

    return element instanceof HTMLElement ? element.getBoundingClientRect().top : undefined;
}

// Something is being sent, and the list will come with it: a page still on its way would cover it
watch(
    () => props.sending,
    (sending) => {
        if (sending) {
            giveUp();
        }
    }
);

watch(
    () => props.items,
    () => {
        failure.value = null;
    }
);

/** Runs before the new page is drawn: where the buttons were is still to be read */
watch(
    () => props.page,
    async () => {
        const before = turning.value ? top() : undefined;
        await nextTick();
        const after = top();

        if (before !== undefined && after !== undefined && after !== before) {
            window.scrollBy({ top: after - before, behavior: 'instant' });
        }
    }
);
</script>

<template>
    <div>
        <ul
            class="divide-y divide-[var(--color-border)] rounded-md border border-default"
            :class="{
                // Only when it takes a while: most pages come before it is seen
                'opacity-60 transition-opacity delay-150 motion-reduce:transition-none': turning,
            }"
            role="list"
            :aria-busy="turning"
        >
            <AnsweredItem
                v-for="(item, index) in items"
                :key="item.id"
                :item="item"
                :open="page === 1 && index === 0 && item.response !== null"
                :testid="testid"
            />
        </ul>

        <template v-if="pages > 1">
            <PagesNav
                ref="nav"
                :page="page"
                :pages="pages"
                :label="pagesLabel"
                :testid="testid"
                @turn="turn"
            />
            <p
                role="alert"
                :class="failure ? 'mt-2 text-sm text-error' : 'sr-only'"
                :data-testid="`${testid}-failed`"
            >
                {{ failure ? t(`transparency.lists.${failure}`) : '' }}
            </p>
        </template>
    </div>
</template>
