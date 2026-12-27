import { reactive } from 'vue';

export type PresenceStatus = 'online' | 'idle' | 'offline';

/**
 * Who is online, from the Instance-wide presence channel (PresenceTracker.vue
 * fills it). Idle Members are online but have whispered that they're away.
 */
const state = reactive({
    online: new Set<number>(),
    idle: new Set<number>(),
});

export function usePresence() {
    function status(memberId: number): PresenceStatus {
        if (!state.online.has(memberId)) {
            return 'offline';
        }

        return state.idle.has(memberId) ? 'idle' : 'online';
    }

    return { state, status };
}
