import type { DutyWeek } from './api';

/**
 * A short label for each resident on duty this month, by color: the first letter of the name, or more letters when
 * two residents' names start the same, so the label alone tells them apart. Days are too narrow for whole names,
 * and the legend spells them out.
 */
export function shortLabels(weeks: DutyWeek[]): Map<number, string> {
    const names = new Map<number, string>();

    for (const week of weeks) {
        if (week.assignee !== null && !names.has(week.assignee.color)) {
            names.set(week.assignee.color, week.assignee.name.trim());
        }
    }

    const labels = new Map<number, string>();

    for (const [color, name] of names) {
        const letters = Array.from(name);
        const others = [...names].filter(([other]) => other !== color).map(([, otherName]) => Array.from(otherName));
        let length = 1;

        while (
            length < letters.length &&
            others.some((other) => other.slice(0, length).join('') === letters.slice(0, length).join(''))
        ) {
            length++;
        }

        labels.set(color, letters.slice(0, length).join('') || '?');
    }

    // Residents with the very same name still get different labels.
    const seen = new Map<string, number>();

    for (const [color, label] of labels) {
        const count = (seen.get(label) ?? 0) + 1;
        seen.set(label, count);

        if (count > 1) {
            labels.set(color, `${label}${count}`);
        }
    }

    return labels;
}
