/*
 * Push notifications on this device (see PushController and the service worker).
 *
 * The installed app asks once, the first time it opens, whether to turn them on; the profile has
 * a switch for this device. Browsers only allow the permission question after a tap, so both
 * start from a button.
 */
import {isInstalled} from './app-install.js';

const ASKED = 'durf-push-asked';
const settings = document.querySelector('[data-push]');

export function isSupported() {
    return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

function post(url, body) {
    return fetch(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': settings.dataset.token},
        body: JSON.stringify(body),
    }).then(response => {
        if (!response.ok) {
            throw new Error(`Push request failed: ${response.status}`);
        }

        return response.json();
    });
}

function applicationServerKey() {
    const base64 = settings.dataset.key.replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(base64 + '='.repeat((4 - base64.length % 4) % 4));

    return Uint8Array.from(raw, character => character.charCodeAt(0));
}

async function currentSubscription() {
    const registration = await navigator.serviceWorker.ready;

    return registration.pushManager.getSubscription();
}

/**
 * Whether this browser receives notifications for the logged-in member.
 */
export async function isSubscribed() {
    const subscription = await currentSubscription();
    if (!subscription) {
        return false;
    }

    return (await post(settings.dataset.statusUrl, {endpoint: subscription.endpoint})).subscribed;
}

/**
 * Asks permission and registers this device. False when the member said no.
 */
export async function subscribe() {
    if (await Notification.requestPermission() !== 'granted') {
        return false;
    }
    const registration = await navigator.serviceWorker.ready;
    const subscription = await registration.pushManager.getSubscription()
        ?? await registration.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: applicationServerKey()});
    const contentEncoding = (PushManager.supportedContentEncodings ?? ['aes128gcm']).includes('aes128gcm') ? 'aes128gcm' : 'aesgcm';
    await post(settings.dataset.subscribeUrl, {...subscription.toJSON(), contentEncoding});

    return true;
}

export async function unsubscribe() {
    const subscription = await currentSubscription();
    if (subscription) {
        await post(settings.dataset.unsubscribeUrl, {endpoint: subscription.endpoint});
        await subscription.unsubscribe();
    }
}

function remember() {
    try {
        localStorage.setItem(ASKED, new Date().toISOString());
    } catch {
        // Private mode: asked again next time
    }
}

function asked() {
    try {
        return localStorage.getItem(ASKED) !== null;
    } catch {
        return true;
    }
}

// The question, once, in the installed app, while the browser hasn't been asked yet
const question = settings?.querySelector('[data-push-ask]');
if (question && isSupported() && isInstalled() && Notification.permission === 'default' && !asked()) {
    question.hidden = false;
    question.querySelector('[data-push-ask-yes]').addEventListener('click', async () => {
        remember();
        question.hidden = true;
        try {
            await subscribe();
        } catch (error) {
            console.warn('Push notifications not turned on', error);
        }
    });
    question.querySelector('[data-push-ask-no]').addEventListener('click', () => {
        remember();
        question.hidden = true;
    });
}

// The switch for this device in the profile
const toggle = document.querySelector('[data-push-device]');
if (toggle && settings) {
    const status = toggle.querySelector('[data-push-device-status]');
    const button = toggle.querySelector('[data-push-device-button]');
    const show = (state) => {
        status.textContent = toggle.dataset[`text${state}`];
        button.hidden = !['On', 'Off'].includes(state);
        button.textContent = state === 'On' ? toggle.dataset.textTurnOff : toggle.dataset.textTurnOn;
        button.dataset.state = state;
    };

    if (!isSupported()) {
        show(/iPhone|iPad|iPod/.test(navigator.userAgent) && !isInstalled() ? 'InstallFirst' : 'Unsupported');
    } else if (Notification.permission === 'denied') {
        show('Blocked');
    } else {
        isSubscribed().then(subscribed => show(subscribed ? 'On' : 'Off')).catch(() => show('Off'));
        button.addEventListener('click', async () => {
            button.disabled = true;
            try {
                if (button.dataset.state === 'On') {
                    await unsubscribe();
                    show('Off');
                } else {
                    show(await subscribe() ? 'On' : (Notification.permission === 'denied' ? 'Blocked' : 'Off'));
                }
            } catch (error) {
                console.warn('Push notifications not changed', error);
            } finally {
                button.disabled = false;
            }
        });
    }
}
