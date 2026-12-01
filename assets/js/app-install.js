/*
 * Makes the portal an installable app: registers the service worker and, on phones where the
 * portal can be installed and isn't yet, shows the install hint (templates/base/install_hint).
 * Closing the hint keeps it away on this device.
 */
const DISMISSED = 'durf-install-hint-dismissed';

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(error => console.warn('Service worker not registered', error));
}

export function isInstalled() {
    return window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
}

function dismissed() {
    try {
        return localStorage.getItem(DISMISSED) !== null;
    } catch {
        return false;
    }
}

function show(hint, variant) {
    hint.querySelectorAll('[data-install-variant]').forEach(element => element.hidden = element.dataset.installVariant !== variant);
    hint.hidden = false;
}

const hint = document.querySelector('[data-install-hint]');
const onPhone = window.matchMedia('(pointer: coarse)').matches;

if (hint && onPhone && !isInstalled() && !dismissed()) {
    hint.querySelector('[data-install-dismiss]').addEventListener('click', () => {
        hint.hidden = true;
        try {
            localStorage.setItem(DISMISSED, new Date().toISOString());
        } catch {
            // Private mode: it comes back next time, which is fine
        }
    });

    // Safari on iOS and iPadOS has no dialog: explain the Share menu (iPadOS says it is a Mac)
    const ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    if (ios) {
        show(hint, 'ios');
    } else {
        // Chrome, Edge and Samsung Internet offer their own install dialog
        window.addEventListener('beforeinstallprompt', event => {
            event.preventDefault();
            show(hint, 'prompt');
            hint.querySelector('[data-install-button]').addEventListener('click', async () => {
                event.prompt();
                const {outcome} = await event.userChoice;
                if (outcome === 'accepted') {
                    hint.hidden = true;
                }
            }, {once: true});
        });
        window.addEventListener('appinstalled', () => hint.hidden = true);
    }
}
