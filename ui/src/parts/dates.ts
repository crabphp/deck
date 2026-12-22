/** Days and times as the panel writes them, "22 Dec 2026, 09:00", and as the server takes them, "2026-12-22T09:00". None has a zone: the field says which it is in. */
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] as const;
export const MONTH_NAMES = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'] as const;

/** A day, with its month from 1. */
export interface Day {
  year: number;
  month: number;
  day: number;
}

const two = (number: number): string => String(number).padStart(2, '0');
export const isoOf = ({ year, month, day }: Day): string => `${String(year).padStart(4, '0')}-${two(month)}-${two(day)}`;
export const lengthOf = (year: number, month: number): number => new Date(Date.UTC(year, month, 0)).getUTCDate();
const isDay = ({ year, month, day }: Day): boolean => year >= 1000 && year <= 9999 && month >= 1 && month <= 12 && day >= 1 && day <= lengthOf(year, month);

/** The day some days after another, across the ends of months. */
export function daysAfter({ year, month, day }: Day, days: number): Day {
  const date = new Date(Date.UTC(year, month - 1, day + days));
  return { year: date.getUTCFullYear(), month: date.getUTCMonth() + 1, day: date.getUTCDate() };
}
/** The same day of another month, or that month's last. */
export function monthsAfter({ year, month, day }: Day, months: number): Day {
  const count = year * 12 + month - 1 + months;
  const next = { year: Math.floor(count / 12), month: (((count % 12) + 12) % 12) + 1 };
  return { ...next, day: Math.min(day, lengthOf(next.year, next.month)) };
}
/** From 0 for a Monday. */
export const weekdayOf = ({ year, month, day }: Day): number => (new Date(Date.UTC(year, month - 1, day)).getUTCDay() + 6) % 7;

/** A value of the server's in its parts, or null when it is none. */
export function read(value: string): { day: Day; time: string } | null {
  const [, year, month, day, time = ''] = /^(\d{4})-(\d\d)-(\d\d)(?:[T ](\d\d:\d\d))?/.exec(value) ?? [];
  if (year === undefined) return null;
  const read = { year: Number(year), month: Number(month), day: Number(day) };
  return isDay(read) ? { day: read, time } : null;
}

export const wordsOf = ({ year, month, day }: Day): string => `${day} ${MONTHS[month - 1]} ${year}`;

/** A value as it is written in the lists. What is no date stays as somebody wrote it. */
export function written(value: string, hasTime: boolean): string {
  const at = read(value);
  if (at === null) return value;
  return hasTime ? `${wordsOf(at.day)}, ${at.time || '00:00'}` : wordsOf(at.day);
}

/** Now, in a zone: a panel's day may be another than its reader's. */
export function nowIn(zone: string | undefined): { day: Day; time: string } {
  let parts: Record<string, string>;
  const options = { year: 'numeric', month: 'numeric', day: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' } as const;
  const split = (timeZone?: string) => Object.fromEntries(new Intl.DateTimeFormat('en', { ...options, ...(timeZone === undefined ? {} : { timeZone }) }).formatToParts(new Date()).map(({ type, value }) => [type, value]));
  try {
    parts = split(zone);
  } catch {
    // A zone PHP knows and this browser does not.
    parts = split();
  }
  return { day: { year: Number(parts.year), month: Number(parts.month), day: Number(parts.day) }, time: `${parts.hour}:${parts.minute}` };
}

/** A time as people type it: "9", "9:30", "0930", "9.30 pm". */
export function timeOf(text: string): string | null {
  const [, hours, minutes = '0', half] = /^(\d{1,2})(?:[:.h]?(\d\d))?(?::\d\d)?\s*(am|pm|a|p)?$/i.exec(text.trim()) ?? [];
  if (hours === undefined) return null;
  let hour = Number(hours);
  if (half !== undefined) {
    if (hour < 1 || hour > 12) return null;
    hour = (hour % 12) + (/^p/i.test(half) ? 12 : 0);
  }
  return hour > 23 || Number(minutes) > 59 ? null : `${two(hour)}:${two(Number(minutes))}`;
}

/**
 * What somebody typed, as the server takes it, or null when it is no date.
 * The day comes before the month, as the panel writes it, unless the year is first.
 */
export function parse(text: string, hasTime: boolean, today: Day): string | null {
  const words = text.trim().replace(/\s+/g, ' ');
  const [, first, rest] =
    /^(\d{4}[-/.]\d{1,2}[-/.]\d{1,2}|\d{1,2}[-/.]\d{1,2}[-/.]\d{2,4}|\d{1,2}\.? ?[a-z]{3,9}\.?(?:,? ?\d{4})?|[a-z]{3,9}\.? \d{1,2}(?:,? \d{4})?|today|tomorrow|yesterday)(?:T|,? ?(?:at )?)(.*)$/i.exec(words) ?? [];
  if (first === undefined || rest === undefined) return null;
  const day = dayOf(first.toLowerCase(), today);
  if (day === null || !isDay(day)) return null;
  if (rest === '') return hasTime ? `${isoOf(day)}T00:00` : isoOf(day);
  const time = timeOf(rest);
  return time === null || !hasTime ? null : `${isoOf(day)}T${time}`;
}

function dayOf(text: string, today: Day): Day | null {
  const near = { today: 0, tomorrow: 1, yesterday: -1 }[text];
  if (near !== undefined) return daysAfter(today, near);
  const numbers = text.match(/\d+/g)?.map(Number) ?? [];
  const word = /[a-z]{3,}/.exec(text)?.[0];
  if (word !== undefined) {
    const month = MONTH_NAMES.findIndex((name) => name.toLowerCase().startsWith(word)) + 1 || (word === 'sept' ? 9 : 0);
    const [day = 0, year = today.year] = numbers;
    return { year, month, day };
  }
  const [a = 0, b = 0, c = 0] = numbers;
  return a > 999 ? { year: a, month: b, day: c } : { year: c < 100 ? 2000 + c : c, month: b, day: a };
}
