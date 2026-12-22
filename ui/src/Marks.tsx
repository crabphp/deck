import type { Mark } from './protocol';

/** What the interface itself needs besides what an admin can ask for. */
type Own = 'search' | 'menu' | 'close' | 'chevron' | 'back' | 'forward' | 'ascending' | 'columns' | 'copy' | 'out' | 'more' | 'empty';

/**
 * Every mark, drawn for Deck on a square of 20 with one width of line. A dot
 * that is filled is a line of no length: its round ends make it.
 */
const PATHS: Record<Mark | Own, string> = {
  yes: 'M4.5 10.5l3.7 3.7 7.3-8',
  no: 'M5.5 5.5l9 9M14.5 5.5l-9 9',
  info: 'M10 2.8a7.2 7.2 0 100 14.4 7.2 7.2 0 000-14.4zM10 9.3v4.2M10 6.5v.01',
  warning: 'M10 3.2l7.3 12.9H2.7L10 3.2zM10 8.3v3.5M10 13.8v.01',
  star: 'M10 2.8l2.2 4.6 5 .7-3.6 3.5.9 5L10 14.2l-4.5 2.4.9-5L2.8 8.1l5-.7L10 2.8z',
  dot: 'M10 7.6a2.4 2.4 0 100 4.8 2.4 2.4 0 000-4.8z',
  up: 'M10 16V4M5 9l5-5 5 5',
  down: 'M10 4v12M5 11l5 5 5-5',
  home: 'M3 9.2L10 3.3l7 5.9M4.8 7.9v8.6h10.4V7.9M8.2 16.5v-4.7h3.6v4.7',
  users: 'M7.6 4a2.8 2.8 0 100 5.6 2.8 2.8 0 000-5.6zM2.2 16.2c.4-2.7 2.6-4.1 5.4-4.1s5 1.4 5.4 4.1M13.2 4.2a2.8 2.8 0 010 5.2M15 12.5c1.6.6 2.6 1.9 2.8 3.7',
  gamepad: 'M6.4 5.6h7.2c2.4 0 3.6 2 4 5.2.4 2.6-.2 4-1.6 4-1.6 0-2.2-2.4-3.6-2.4H7.6c-1.4 0-2 2.4-3.6 2.4-1.4 0-2-1.4-1.6-4 .4-3.2 1.6-5.2 4-5.2zM7 7.7v2.6M5.7 9h2.6M12.2 9.8v.01M14 8.2v.01',
  ticket: 'M2.8 5.2h14.4v3a1.9 1.9 0 000 3.6v3H2.8v-3a1.9 1.9 0 000-3.6v-3zM12 5.4v1.3M12 9.3v1.4M12 13.3v1.3',
  news: 'M3 4h11.2v10.6c0 1 .6 1.7 1.4 1.7s1.4-.7 1.4-1.7V7.5h-2.8M15.6 16.3H4.6C3.6 16.3 3 15.6 3 14.6V4M5.8 7h5.6v2.8H5.8zM5.8 12.8h5.6',
  chart: 'M3.2 3.2v13.6h13.6M6.8 13.6v-3M10.2 13.6V6.8M13.6 13.6V9',
  disk: 'M10 3.2c-3.7 0-6.4 1-6.4 2.4S6.3 8 10 8s6.4-1 6.4-2.4S13.7 3.2 10 3.2zM3.6 5.6v8.8c0 1.4 2.7 2.4 6.4 2.4s6.4-1 6.4-2.4V5.6M3.6 10c0 1.4 2.7 2.4 6.4 2.4s6.4-1 6.4-2.4',
  chat: 'M3 4h14v9.6H9.3l-3.7 3v-3H3V4zM6.6 7.5h6.8M6.6 10.2h4.2',
  flag: 'M4.6 17.2V3.4M4.6 4.2c3.6-1.6 6 1.5 11 0l-1.8 3.9 1.8 3.9c-5 1.5-7.4-1.6-11 0',
  trophy: 'M6.2 3.2h7.6v5c0 2.4-1.5 4-3.8 4s-3.8-1.6-3.8-4v-5zM6.2 4.8H3.1c0 2.7 1.2 4.2 3.3 4.5M13.8 4.8h3.1c0 2.7-1.2 4.2-3.3 4.5M10 12.2v2.8M6.8 16.8h6.4M10 15l-1.6 1.8M10 15l1.6 1.8',
  box: 'M10 2.7l6.7 3.5v7.6L10 17.3l-6.7-3.5V6.2L10 2.7zM3.5 6.3L10 9.8l6.5-3.5M10 9.8v7.3',
  trash: 'M3.6 5.6h12.8M7.6 5.4V3.3h4.8v2.1M5 5.8l.8 11h8.4l.8-11M8.4 8.8v5M11.6 8.8v5',
  search: 'M8.8 3.4a5.4 5.4 0 100 10.8 5.4 5.4 0 000-10.8zM12.8 12.8l3.9 3.9',
  menu: 'M3.5 5.5h13M3.5 10h13M3.5 14.5h13',
  close: 'M5.5 5.5l9 9M14.5 5.5l-9 9',
  chevron: 'M6 8l4 4 4-4',
  back: 'M11.8 5.5L7.3 10l4.5 4.5',
  forward: 'M8.2 5.5l4.5 4.5-4.5 4.5',
  ascending: 'M10 15.5v-11M5.6 8.8L10 4.5l4.4 4.3',
  columns: 'M3 4h14v12H3V4zM7.7 4v12M12.3 4v12',
  copy: 'M7.2 7.2h9.3v9.3H7.2V7.2zM4.8 12.8H3.5V3.5h9.3v1.3',
  out: 'M8.2 3.5H3.8v13h4.4M8 10h8.7M13.3 6.5l3.5 3.5-3.5 3.5',
  more: 'M6 12.2l4-4 4 4',
  empty: 'M3 11.5L5.2 4.5h9.6L17 11.5v4.7H3v-4.7zM3.2 11.5h4l1 2h3.6l1-2h4',
};

export function MarkOf({ mark, className = '' }: { mark: Mark | Own; className?: string }) {
  return (
    <svg className={`mark ${className}`} viewBox="0 0 20 20" aria-hidden="true">
      <path d={PATHS[mark]} />
    </svg>
  );
}
