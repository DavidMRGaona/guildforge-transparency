import { shallowRef, watch, type ShallowRef } from 'vue';

/** The last value the server gave, kept once it stops sending one: what is open still needs it */
export function lastKnown<T>(source: () => T | undefined): ShallowRef<T | undefined> {
    const known = shallowRef(source());

    watch(source, (value) => {
        if (value !== undefined) {
            known.value = value;
        }
    });

    return known;
}
