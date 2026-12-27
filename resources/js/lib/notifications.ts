/**
 * In-tab browser notifications (no Web Push in v1): shown only while a tab of
 * the app is open, once the Member has allowed them.
 */
export function notificationsSupported(): boolean {
    return typeof window !== 'undefined' && 'Notification' in window;
}

export function notificationPermission():
    | NotificationPermission
    | 'unsupported' {
    return notificationsSupported() ? Notification.permission : 'unsupported';
}

export async function requestNotificationPermission(): Promise<
    NotificationPermission | 'unsupported'
> {
    if (!notificationsSupported()) {
        return 'unsupported';
    }

    return Notification.requestPermission();
}

export function notify(
    title: string,
    body: string,
    tag: string,
    onClick: () => void,
): void {
    if (notificationPermission() !== 'granted') {
        return;
    }

    const notification = new Notification(title, { body, tag });
    notification.onclick = () => {
        window.focus();
        onClick();
        notification.close();
    };
}
