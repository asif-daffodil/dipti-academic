/** Show an edit window in whole days when possible, otherwise in hours. */
export function formatEditWindow(hours: number): string {
    if (hours >= 24 && hours % 24 === 0) {
        const days = hours / 24;

        return `${days} ${days === 1 ? 'day' : 'days'}`;
    }

    return `${hours} ${hours === 1 ? 'hour' : 'hours'}`;
}
