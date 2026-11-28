/**
 * Turkish display format for an exact decimal string, mirroring
 * backend PriceInput::formatTr without float conversion.
 */
export function formatPriceTr(value: string): string {
    const normalized = value.trim().replace(',', '.');
    const parts = normalized.split('.');
    const int = parts[0] !== '' ? parts[0] : '0';
    const frac = (parts[1] ?? '').slice(0, 2).padEnd(2, '0');

    let grouped = '';
    for (let i = 0; i < int.length; i++) {
        if (i > 0 && (int.length - i) % 3 === 0) {
            grouped += '.';
        }
        grouped += int[i];
    }

    return `${grouped},${frac} ₺`;
}
