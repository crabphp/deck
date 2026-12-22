// Written by `composer protocol` from src/Protocol/Protocol.php. Change it there.

/** The colours a value can have. */
export type Color = "gray" | "amber" | "green" | "orange" | "red" | "blue";

/** The marks an icon can be. */
export type Mark = "yes" | "no" | "info" | "warning" | "star" | "dot" | "up" | "down" | "home" | "users" | "gamepad" | "ticket" | "news" | "chart" | "disk" | "chat" | "flag" | "trophy" | "box" | "trash";

/** What a field of a form holds. */
export type FieldValue = string | boolean;

/** A value of a row, already written the way it is shown. */
export interface Value {
  text: string;
  badge?: Color;
  color?: Color;
  icon?: Mark;
  link?: string;
  tip?: string;
  copy?: string;
  image?: string;
  code?: "json" | "text";
}

/** One choice of a select. */
export interface Option {
  value: string;
  label: string;
}

/** GET /api/panel: what stands around every screen. */
export interface Panel {
  name: string;
  person: Person;
  menu: MenuItem[];
}

/** Whoever uses the panel. The id is how the application knows them, and no two have one. */
export interface Person {
  id: string;
  name: string;
}

/** A screen in the menu, and its address under the panel's. Items of one group follow one another. */
export interface MenuItem {
  label: string;
  to: string;
  group?: string;
  badge?: string;
  mark?: Mark;
}

/** POST /api/session. It answers Panel; 422 when the two do not go together, and 429 after too many tries, both with words to show. DELETE /api/session answers 204. Every other address answers 401 to nobody. */
export interface SignIn {
  name: string;
  password: string;
}

/** GET /api/r/{resource}, and /api/part?resource=&key=&id= for one inside a row's page. Both take q, sort, filter[name] and after. */
export interface List {
  title: string;
  search?: string;
  columns: Column[];
  filters: Filter[];
  sort: string | null;
  rows: Row[];
  next: string | null;
  total?: number;
  empty?: string;
}

/** A column of a list. One that is "off" is hidden until asked for, and only a "toggleable" one may be hidden or shown. */
export interface Column {
  name: string;
  label: string;
  is: "text" | "image" | "icon" | "code";
  help?: string;
  sortable?: true;
  end?: true;
  mono?: true;
  toggleable?: true;
  off?: true;
}

/** A row of a list: a cell for each column, and the screen it opens, or a whole address, https://..., elsewhere. */
export interface Row {
  key: string;
  to?: string;
  cells: (Value | null)[];
}

/** What a list can be narrowed by. Its value is what applies now, its default included: an option's, "1" for a toggle, "yes" or "no". Left out of the address the default applies, and sent empty, filter[name]=, nothing does. */
export interface Filter {
  is: "select" | "toggle" | "yes-no";
  name: string;
  label: string;
  options?: Option[];
  value: string | null;
}

/** GET /api/p/{page}, /api/r/{resource}/{key} and /api/r/{resource}/new: one screen. */
export interface Screen {
  title: string;
  blocks: Block[];
  form?: FormStart;
}

/** What a form holds when it is opened. */
export interface FormStart {
  resource: string;
  values: Record<string, FieldValue>;
  state: FormState;
}

/** What of a form is hidden, by the blocks' ids, and required, by the fields' names. */
export interface Shown {
  hidden: string[];
  required: string[];
}

/** What a yes-or-no field makes of the form at once, before the server has answered. */
export interface Switch {
  on: Shown;
  off: Shown;
}

/** What the server says of a form as it is filled in now. */
export interface FormState {
  hidden: string[];
  required: string[];
  options: Record<string, Option[]>;
  switches: Record<string, Switch>;
}

/** POST /api/live: the live fields that changed since the last answer, with the whole form. */
export interface Change {
  resource: string;
  turn: number;
  values: Record<string, FieldValue>;
  changed: string[];
  byHand: string[];
}

/** Its answer: what the server set, and the form's state after it. */
export interface Changed {
  turn: number;
  set: Record<string, FieldValue>;
  state: FormState;
}

/** Any answer that is an error. */
export interface Failure {
  error: Problem;
}

/** What went wrong, in words for whoever uses the panel. */
export interface Problem {
  status: number;
  message: string;
}

export interface SectionBlock {
  is: "section";
  id?: string;
  title?: string;
  columns?: number;
  closed?: boolean;
  in: Block[];
}

export interface ColumnsBlock {
  is: "columns";
  id?: string;
  columns: number;
  in: Block[];
}

export interface AsideBlock {
  is: "aside";
  id?: string;
  title?: string;
  in: Block[];
}

export interface NoteBlock {
  is: "note";
  id?: string;
  text: string;
  color?: Color;
}

export interface TextBlock {
  is: "text";
  name: string;
  label: string;
  help?: string;
  value: Value | null;
  placeholder?: string;
  mono?: boolean;
  big?: boolean;
}

export interface ImageBlock {
  is: "image";
  name: string;
  label: string;
  help?: string;
  value: Value | null;
  placeholder?: string;
}

export interface IconBlock {
  is: "icon";
  name: string;
  label: string;
  help?: string;
  value: Value | null;
  placeholder?: string;
}

export interface CodeBlock {
  is: "code";
  name: string;
  label: string;
  help?: string;
  value: Value | null;
  placeholder?: string;
}

export interface TextInputBlock {
  is: "text-input";
  id: string;
  name: string;
  label: string;
  help?: string;
  live?: boolean;
  placeholder?: string;
}

export interface TextareaBlock {
  is: "textarea";
  id: string;
  name: string;
  label: string;
  help?: string;
  live?: boolean;
  placeholder?: string;
}

export interface SelectBlock {
  is: "select";
  id: string;
  name: string;
  label: string;
  help?: string;
  live?: boolean;
  placeholder?: string;
  options?: Option[];
}

export interface ToggleBlock {
  is: "toggle";
  id: string;
  name: string;
  label: string;
  help?: string;
  live?: boolean;
}

export interface DateTimeBlock {
  is: "date-time";
  id: string;
  name: string;
  label: string;
  help?: string;
  live?: boolean;
  zone: string;
}

export interface TableBlock {
  is: "table";
  id: string;
  title: string;
}

export interface RelatedBlock {
  is: "related";
  id: string;
  title: string;
}

export interface StatsBlock {
  is: "stats";
  id: string;
  title: string;
}

export interface ChartBlock {
  is: "chart";
  id: string;
  title: string;
}

/** Anything a screen is made of. */
export type Block =
  | SectionBlock
  | ColumnsBlock
  | AsideBlock
  | NoteBlock
  | TextBlock
  | ImageBlock
  | IconBlock
  | CodeBlock
  | TextInputBlock
  | TextareaBlock
  | SelectBlock
  | ToggleBlock
  | DateTimeBlock
  | TableBlock
  | RelatedBlock
  | StatsBlock
  | ChartBlock;
