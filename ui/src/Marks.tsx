import Add01 from '@hugeicons/core-free-icons/Add01Icon';
import Alert02 from '@hugeicons/core-free-icons/Alert02Icon';
import ArrowDown01 from '@hugeicons/core-free-icons/ArrowDown01Icon';
import ArrowLeft01 from '@hugeicons/core-free-icons/ArrowLeft01Icon';
import ArrowRight01 from '@hugeicons/core-free-icons/ArrowRight01Icon';
import ArrowUp01 from '@hugeicons/core-free-icons/ArrowUp01Icon';
import ArrowUp02 from '@hugeicons/core-free-icons/ArrowUp02Icon';
import Calendar03 from '@hugeicons/core-free-icons/Calendar03Icon';
import Cancel01 from '@hugeicons/core-free-icons/Cancel01Icon';
import ChartColumn from '@hugeicons/core-free-icons/ChartColumnIcon';
import CircleSmall from '@hugeicons/core-free-icons/CircleSmallIcon';
import Copy01 from '@hugeicons/core-free-icons/Copy01Icon';
import Crop from '@hugeicons/core-free-icons/CropIcon';
import Delete02 from '@hugeicons/core-free-icons/Delete02Icon';
import File02 from '@hugeicons/core-free-icons/File02Icon';
import Heading from '@hugeicons/core-free-icons/HeadingIcon';
import Inbox from '@hugeicons/core-free-icons/InboxIcon';
import LayoutThreeColumn from '@hugeicons/core-free-icons/LayoutThreeColumnIcon';
import LeftToRightListBullet from '@hugeicons/core-free-icons/LeftToRightListBulletIcon';
import LeftToRightListNumber from '@hugeicons/core-free-icons/LeftToRightListNumberIcon';
import Link04 from '@hugeicons/core-free-icons/Link04Icon';
import Logout01 from '@hugeicons/core-free-icons/Logout01Icon';
import Menu01 from '@hugeicons/core-free-icons/Menu01Icon';
import MoreHorizontal from '@hugeicons/core-free-icons/MoreHorizontalIcon';
import QuoteUp from '@hugeicons/core-free-icons/QuoteUpIcon';
import Rotate01 from '@hugeicons/core-free-icons/Rotate01Icon';
import Search01 from '@hugeicons/core-free-icons/Search01Icon';
import SourceCode from '@hugeicons/core-free-icons/SourceCodeIcon';
import LayoutTable01 from '@hugeicons/core-free-icons/LayoutTable01Icon';
import TextBold from '@hugeicons/core-free-icons/TextBoldIcon';
import TextItalic from '@hugeicons/core-free-icons/TextItalicIcon';
import Tick02 from '@hugeicons/core-free-icons/Tick02Icon';
import Upload01 from '@hugeicons/core-free-icons/Upload01Icon';
import SidebarLeft from '@hugeicons/core-free-icons/SidebarLeftIcon';
import Sun03 from '@hugeicons/core-free-icons/Sun03Icon';
import Moon02 from '@hugeicons/core-free-icons/Moon02Icon';
import Computer from '@hugeicons/core-free-icons/ComputerIcon';
import FilterHorizontal from '@hugeicons/core-free-icons/FilterHorizontalIcon';
import Download04 from '@hugeicons/core-free-icons/Download04Icon';
import Bookmark02 from '@hugeicons/core-free-icons/Bookmark02Icon';
import Undo02 from '@hugeicons/core-free-icons/Undo02Icon';
import ArrowExpand01 from '@hugeicons/core-free-icons/ArrowExpand01Icon';
import Keyboard from '@hugeicons/core-free-icons/KeyboardIcon';
import CheckmarkSquare02 from '@hugeicons/core-free-icons/CheckmarkSquare02Icon';
import PencilEdit02 from '@hugeicons/core-free-icons/PencilEdit02Icon';
import { createContext, use, useMemo, type ReactNode, type SVGProps } from 'react';
import type { Drawing } from './protocol';

/**
 * What the interface itself needs, out of the same set that an admin names its
 * icons from: Hugeicons' free ones, https://hugeicons.com, under the MIT
 * licence. Each is imported by itself, so that no other is in the build.
 */
const OWN = {
  search: Search01,
  menu: Menu01,
  close: Cancel01,
  chevron: ArrowDown01,
  back: ArrowLeft01,
  forward: ArrowRight01,
  ascending: ArrowUp02,
  columns: LayoutThreeColumn,
  table: LayoutTable01,
  chart: ChartColumn,
  calendar: Calendar03,
  turn: Rotate01,
  cut: Crop,
  copy: Copy01,
  out: Logout01,
  more: ArrowUp01,
  empty: Inbox,
  dots: MoreHorizontal,
  file: File02,
  bold: TextBold,
  italic: TextItalic,
  heading: Heading,
  bullets: LeftToRightListBullet,
  numbers: LeftToRightListNumber,
  quote: QuoteUp,
  source: SourceCode,
  link: Link04,
  yes: Tick02,
  no: Cancel01,
  warning: Alert02,
  trash: Delete02,
  plus: Add01,
  upload: Upload01,
  edit: PencilEdit02,
  select: CheckmarkSquare02,
  keyboard: Keyboard,
  open: ArrowExpand01,
  undo: Undo02,
  save: Bookmark02,
  download: Download04,
  filter: FilterHorizontal,
  system: Computer,
  moon: Moon02,
  sun: Sun03,
  side: SidebarLeft,
  dot: CircleSmall,
};
export type Own = keyof typeof OWN;

/** One of the interface's own icons. It is only for the eye: what it means stands beside it in words. */
export function MarkOf({ mark, className = '' }: { mark: Own; className?: string }) {
  return (
    <svg className={`mark ${className}`} viewBox="0 0 24 24" aria-hidden="true">
      {OWN[mark].map(([Shape, { d, cx, cy, r, fill, x, y, width, height, rx }], index) =>
        Shape === 'circle' ? <circle key={index} cx={cx} cy={cy} r={r} {...filled(fill)} /> : Shape === 'rect' ? <rect key={index} x={x} y={y} width={width} height={height} rx={rx} /> : <path key={index} d={String(d)} {...filled(fill)} />,
      )}
    </svg>
  );
}
/** A dot is filled in the set, and its line would only make it larger. */
const filled = (fill: unknown): SVGProps<SVGPathElement & SVGCircleElement> => (fill === undefined ? {} : { fill: 'currentColor', stroke: 'none' });

/** The drawings of all icons that this person's screens can name, as PHP sent them with the panel. */
const IconsContext = createContext<Record<string, Drawing>>({});

/** What is drawn inside may name these icons too, beside those that are known around it. */
export function Icons({ icons, children }: { icons: Record<string, Drawing> | undefined; children: ReactNode }) {
  const around = use(IconsContext);
  const all = useMemo(() => (icons === undefined ? around : { ...around, ...icons }), [around, icons]);
  return <IconsContext value={all}>{children}</IconsContext>;
}

/** An icon that PHP named. */
export function IconOf({ name, className = '' }: { name: string; className?: string }) {
  const { line, fill, odd } = use(IconsContext)[name] ?? {};
  return (
    <svg className={`mark ${className}`} viewBox="0 0 24 24" aria-hidden="true" data-icon={name}>
      {line !== undefined && <path d={line} />}
      {fill !== undefined && <path d={fill} fill="currentColor" stroke="none" />}
      {odd !== undefined && <path d={odd} fill="currentColor" fillRule="evenodd" stroke="none" />}
    </svg>
  );
}
