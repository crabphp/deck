// Written by `composer protocol` from src/Protocol/Protocol.php. Change it there.

/** The colours a value can have. */
export type Color = "gray" | "amber" | "green" | "orange" | "red" | "blue";

/** An icon of Hugeicons' free set, by its name: "user-group". Its drawing is in Panel.icons, or in "icons" beside what names it. */
export type Mark = string;

/** Where an action stands: on each row of a list, on several chosen, at the list's head, or on a row's page. */
export type At = "row" | "bulk" | "header" | "page";

/** What a field of a form holds: a list of values for a select of many, of ids for an upload, of rows for a repeater. */
export type FieldValue = string | boolean | string[] | Item[];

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
  html?: string;
  ink?: Color;
  under?: string;
  tag?: string;
  picture?: string;
}

/** One choice of a select. "text" is a few words about it, and "ink" the colour of its icon. */
export interface Option {
  value: string;
  label: string;
  text?: string;
  icon?: Mark;
  ink?: Color;
}

/** GET /api/panel: what stands around every screen. */
export interface Panel {
  name: string;
  person: Person;
  menu: MenuItem[];
  icons: Record<string, Drawing>;
}

/** An icon as the data of paths on a square of 24: "line" is drawn 1.5 wide with round ends, "fill" is filled, and "odd" is filled by the even-odd rule, all in the colour of the text. */
export interface Drawing {
  line?: string;
  fill?: string;
  odd?: string;
}

/** Whoever uses the panel. The id is how the application knows them, and no two have one. */
export interface Person {
  id: string;
  name: string;
  picture?: string;
}

/** A screen in the menu, and its address under the panel's. Items of one group follow one another. "new" is what making a row of it is called, for whoever may; its form is at "to" with "/new" after it. */
export interface MenuItem {
  label: string;
  to: string;
  group?: string;
  badge?: string;
  mark?: Mark;
  new?: string;
}

/** Where a part leads for the rest of it. */
export interface More {
  label: string;
  link: string;
}

/** GET /api/search?q=: the rows of every list this person may see that have the words in what the list itself searches, a few of each. A list that has none is left out. */
export interface Found {
  groups: FoundGroup[];
  icons?: Record<string, Drawing>;
}

/** What was found in one list. "to" is that list, and "more" is there when it has others. */
export interface FoundGroup {
  label: string;
  to: string;
  mark?: Mark;
  rows: FoundRow[];
  more?: true;
}

/** A row that was found: what it is called, a few words more, and the screen it opens. */
export interface FoundRow {
  key: string;
  title: string;
  text?: string;
  picture?: string;
  to?: string;
}

/** POST /api/session. It answers Panel; 422 when the two do not go together, and 429 after too many tries, both with words to show. DELETE /api/session answers 204. Every other address answers 401 to nobody. */
export interface SignIn {
  name: string;
  password: string;
}

/** GET /api/r/{resource}, and GET /api/part for one inside a page. Both take q, sort, filter[name] and after. */
export interface List {
  title: string;
  text?: string;
  search?: string;
  columns: Column[];
  filters: Filter[];
  sort: string | null;
  actions: Act[];
  bulk: Act[];
  header: Act[];
  rows: Row[];
  next: string | null;
  total?: number;
  empty?: string;
  icons?: Record<string, Drawing>;
  per?: number;
  one?: string;
  summary?: Sum[];
  views?: View[];
  export?: true;
  whole?: true;
  cards?: true;
}

/** A number under a list, and what is counted: "5,739" "games". */
export interface Sum {
  value: string;
  label: string;
}

/** A setting of a list by a name. "query" is what the list is asked with, "filter[plan]=pro&sort=-name"; empty, it is the list as it is at first. */
export interface View {
  label: string;
  query: string;
}

/** GET /api/counts/{resource}: how many rows a list that says its total has in all, and in each of its views by their names. With "of" and the list's own q and filter[name] it is how many each option of that filter would leave, by their values, when it has a few. */
export interface Counts {
  all?: number;
  views?: Record<string, number>;
  options?: Record<string, number>;
}

/** POST /api/export/{resource}: answers the rows as a file of comma-separated values, those of these keys, or all there are for the list's q, sort and filters. "columns" names those that are wanted; without it all are. */
export interface Export {
  q?: string;
  sort?: string;
  filter?: Record<string, string>;
  columns?: string[];
  keys?: string[];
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

/** A row of a list: a cell for each column, and the screen it opens, or a whole address, https://..., elsewhere. "can" names the list's actions this row has for this person, "off" those of them that are shown and cannot be used now, and "links" where those that are links lead. */
export interface Row {
  key: string;
  to?: string;
  cells: (Value | null)[];
  can: string[];
  off?: string[];
  links?: Record<string, string>;
}

/** What a list can be narrowed by. Its value is what applies now, its default included: an option's, "1" for a toggle, "yes" or "no". Left out of the address the default applies, and sent empty, filter[name]=, nothing does. */
export interface Filter {
  is: "select" | "toggle" | "yes-no";
  name: string;
  label: string;
  options?: Option[];
  search?: true;
  kept?: true;
  many?: true;
  default?: string;
  value: string | null;
}

/** GET /api/p/{page}, /api/r/{resource}/{key}, /api/r/{resource}/new and /api/r/{resource}/{key}/edit: one screen. */
export interface Screen {
  title: string;
  text?: string;
  filters?: Filter[];
  blocks: Block[];
  form?: FormStart;
  actions: Act[];
  icons?: Record<string, Drawing>;
  head?: Head;
}

/** What stands around a row's title: what one of its kind is called, its picture, a line under the title and a few marks. */
export interface Head {
  one: string;
  key: string;
  title: string;
  picture?: string;
  under?: Value;
  marks?: Value[];
}

/** The same for a block "talk": what was written to one another, the first first. */
export interface Talk {
  title: string;
  text?: string;
  messages: Message[];
  empty?: string;
  icons?: Record<string, Drawing>;
}

/** What someone wrote, and when in words; "tip" is the time itself. "ours" is one of whoever answers for the application. */
export interface Message {
  who: string;
  text: string;
  at?: string;
  tip?: string;
  picture?: string;
  ours?: true;
}

/** GET /api/part?page=&id=, or ?resource=&key=&id= on a row's page, for a block "stats": some numbers. Every part of a page is asked for so. It takes the page's filters as on[name], and filter[name] is a filter of its own. */
export interface Stats {
  title: string;
  text?: string;
  stats: Stat[];
  icons?: Record<string, Drawing>;
}

/** A number, written as it is shown, with some words under it and how it went lately. */
export interface Stat {
  label: string;
  value: string;
  text?: string;
  color?: Color;
  mark?: Mark;
  trend?: number[];
  link?: string;
  chart?: Chart;
}

/** The same for a block "chart". Each series has a value for each label, or null where there is none. "min" and "max" are the ends of the axis when it is said where they are, and "unit" is what is counted. What is stacked may have values below nothing, which are stacked downwards. A "rank" is one bar for each label, the "share" of each label is its part of one bar, and in "heat" each series is a row of boxes, the darker the more. */
export interface Chart {
  title: string;
  text?: string;
  is: "line" | "bar" | "rank" | "share" | "heat";
  labels: string[];
  series: Series[];
  unit?: string;
  min?: number;
  max?: number;
  stacked?: true;
  filters?: Filter[];
  empty?: string;
  links?: (string | null)[];
}

/** One line, or the bars of one colour. "shown" has each value as it is written, unit and all. A "color" is only there when it means something; any other is the interface's to choose. One that is a "line" is drawn as one over the bars of the others, to compare them with. */
export interface Series {
  name: string;
  values: (number | null)[];
  shown: (string | null)[];
  color?: Color;
  line?: true;
}

/** Something to do. One with a "link" is a link. One with a "form" is asked for with GET /api/act when it is pressed, which has the dialog to show, be it one without fields. One with "confirm" alone has its dialog here. "quiet" shows the mark alone, with the label for those who hear it. On a screen "off" is one that cannot be used now; in a list the row says so. */
export interface Act {
  name: string;
  label: string;
  mark?: Mark;
  color?: "red" | "gray" | "amber";
  quiet?: true;
  link?: string;
  newTab?: true;
  confirm?: Confirm;
  form?: true;
  queued?: true;
  off?: true;
  open?: true;
}

/** What is asked before an action is done, and the button that does it. */
export interface Confirm {
  title: string;
  text?: string;
  button: string;
}

/** GET /api/act?resource=&action=&at=, or page= in place of resource=, with key, or with owner and part, as they apply: the dialog of an action. For several rows it has no key. */
export interface ActForm {
  title: string;
  text?: string;
  button: string;
  color?: "red" | "gray" | "amber";
  blocks: Block[];
  form: FormStart;
}

/** POST /api/act: does it, to the rows of these keys: one with at=row and at=page, one or more with at=bulk, none with at=header and on a page that is about no row. It answers Done, or 422 with the form's errors. "once" is a text of the browser's own making, at least 16 characters of A-Z, a-z, 0-9, "-" and "_", new for each time something is meant to be done, and the same when it is only sent again: what was done already is then not done twice, and answered as it was. After an error that has a status it may be used again. */
export interface ActNow {
  resource?: string;
  page?: string;
  action: string;
  at: At;
  owner?: string;
  part?: string;
  on?: Record<string, string>;
  keys: string[];
  values?: Record<string, FieldValue>;
  once: string;
}

/** POST /api/r/{resource} makes a row and PATCH /api/r/{resource}/{key} changes one; both answer Done. The values are the whole form's, and "changed" names those that are not what the form opened with, by whoever: only they are written. A new row is written whole. DELETE /api/r/{resource}/{key} has no body and answers Done. "opened" is what each field in "changed" held when the form was opened, as it was sent. Of a repeater only rows that were in it then are deleted by being left out, and only what is not as it was then is written. When a field that is to be written holds something else by now, someone else changed it: nothing is saved, and the answer is 409 with "now" in the error. Sent again with that as "opened", it is written over what they wrote. */
export interface Save {
  values: Record<string, FieldValue>;
  changed: string[];
  opened?: Record<string, FieldValue>;
  once: string;
}

/** It is done, as far as it could be. Without "to" what is seen is asked for again. "failed" are the rows it could not be done to, and "run" is one that goes on, for GET /api/runs/{id}. */
export interface Done {
  message?: string;
  to?: string;
  failed?: FailedRow[];
  run?: string;
}

/** A row something could not be done to, what it is called, and why. */
export interface FailedRow {
  key: string;
  title: string;
  message: string;
}

/** GET /api/runs/{id}: how far an action is that goes on after its answer, asked by whoever began it. "done" counts those that failed too, of which the first 100 are told. */
export interface Run {
  title: string;
  total: number;
  done: number;
  failures: number;
  failed: FailedRow[];
  ended: boolean;
}

/** What a form holds when it is opened, and which it is. "button" is what saves it or does it. "files" are those its upload fields hold already, by their ids. */
export interface FormStart {
  resource?: string;
  page?: string;
  key?: string;
  action?: string;
  at?: At;
  owner?: string;
  part?: string;
  on?: Record<string, string>;
  button: string;
  values: Record<string, FieldValue>;
  state: FormState;
  files?: Record<string, File>;
}

/** The shape of a picture: 16 by 9. */
export interface Ratio {
  width: number;
  height: number;
}

/** A file of a form. POST /api/files answers one: a multipart form with the fields that say which form it is (resource, key, action, at, owner, part), "field" and "file". It waits an hour to be saved, for whoever sent it. "image" is an address to show it by, as src takes it. */
export interface File {
  id: string;
  name: string;
  size?: number;
  image?: string;
}

/** A row of a repeater. One that is there already has a key, and one left out that the form was opened with is deleted. */
export interface Item {
  key?: string;
  values: Record<string, FieldValue>;
}

/** GET /api/options, with the fields that say which form it is, "field" and "q": what a select with "search" offers for it, some 50 at most. In a repeater the field is "releases.system". For a filter with "search" there is "filter" in place of "field", and no action: the resource, or the page or the owner with the part, say whose filter it is. */
export interface Options {
  options: Option[];
}

/** POST /api/preview { text }: Markdown as HTML. PHP made every tag of it, and what was written is text in them, so it is safe to put in the page. */
export interface Preview {
  html: string;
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

/** POST /api/live: the live fields that changed since the last answer, with the whole form and which it is. */
export interface Change {
  resource?: string;
  page?: string;
  key?: string;
  action?: string;
  at?: At;
  owner?: string;
  part?: string;
  on?: Record<string, string>;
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

/** What went wrong, in words for whoever uses the panel. "fields" are whole sentences by the field's name, or by "releases.0.sha1" in a repeater. "now" is what fields hold that someone else changed while the form was open. */
export interface Problem {
  status: number;
  message: string;
  fields?: Record<string, string[]>;
  now?: Now;
}

/** What someone else wrote meanwhile in fields that a form changes too, with the files and the options that these show. A repeater is as the form was opened with it, but for the fields that were changed. */
export interface Now {
  values: Record<string, FieldValue>;
  files?: Record<string, File>;
  options?: Record<string, Option[]>;
}

export interface SectionBlock {
  is: "section";
  id?: string;
  title?: string;
  text?: string;
  columns?: number;
  closed?: boolean;
  facts?: true;
  actions?: Act[];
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
  type?: "email" | "url" | "number";
  max?: number;
}

export interface TextareaBlock {
  is: "textarea";
  id: string;
  name: string;
  label: string;
  help?: string;
  live?: boolean;
  placeholder?: string;
  max?: number;
}

export interface MarkdownBlock {
  is: "markdown";
  id: string;
  name: string;
  label: string;
  help?: string;
  live?: boolean;
  placeholder?: string;
  max?: number;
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
  many?: true;
  search?: true;
}

export interface RadioBlock {
  is: "radio";
  id: string;
  name: string;
  label: string;
  help?: string;
  live?: boolean;
  options: Option[];
  inline?: true;
  cards?: true;
}

export interface ToggleBlock {
  is: "toggle";
  id: string;
  name: string;
  label: string;
  help?: string;
  live?: boolean;
}

export interface DateBlock {
  is: "date";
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

export interface UploadBlock {
  is: "upload";
  id: string;
  name: string;
  label: string;
  help?: string;
  live?: boolean;
  accept?: string[];
  image?: true;
  max: number;
  kept?: true;
  cut?: true | Ratio;
}

export interface RepeaterBlock {
  is: "repeater";
  id: string;
  name: string;
  label: string;
  help?: string;
  live?: boolean;
  in: Block[];
  columns?: number;
  simple?: true;
  add: string;
  min?: number;
  max?: number;
  start: Record<string, FieldValue>;
}

export interface TableBlock {
  is: "table";
  id: string;
  title: string;
  wide?: true;
  anchor?: string;
  every?: number;
  height?: number;
  span?: number;
  more?: More;
}

export interface RelatedBlock {
  is: "related";
  id: string;
  title: string;
  wide?: true;
  anchor?: string;
  every?: number;
  height?: number;
  span?: number;
  more?: More;
}

export interface StatsBlock {
  is: "stats";
  id: string;
  title: string;
  wide?: true;
  anchor?: string;
  every?: number;
  height?: number;
  span?: number;
  more?: More;
}

export interface ChartBlock {
  is: "chart";
  id: string;
  title: string;
  wide?: true;
  anchor?: string;
  every?: number;
  height?: number;
  span?: number;
  more?: More;
}

export interface TalkBlock {
  is: "talk";
  id: string;
  title: string;
  wide?: true;
  anchor?: string;
  every?: number;
  height?: number;
  span?: number;
  more?: More;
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
  | MarkdownBlock
  | SelectBlock
  | RadioBlock
  | ToggleBlock
  | DateBlock
  | DateTimeBlock
  | UploadBlock
  | RepeaterBlock
  | TableBlock
  | RelatedBlock
  | StatsBlock
  | ChartBlock
  | TalkBlock;
