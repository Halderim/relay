import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

/** The Instance name (a Setting), kept current from the shared props. */
let instanceName = '';

// The language can change on any visit (a new profile choice, a new Instance
// default), so <html lang> follows the page.
router.on('navigate', (event) => {
    const props = event.detail.page.props as { name?: string; locale?: string };
    instanceName = props.name ?? instanceName;

    if (props.locale) {
        document.documentElement.lang = props.locale;
    }
});

void createInertiaApp({
    title: (title) =>
        title && instanceName
            ? `${title} - ${instanceName}`
            : title || instanceName,
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
            case name.startsWith('setup/'):
            case name.startsWith('join/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
