import type { Block, FieldValue, Head } from '../protocol';
import { useForm, type OpenForm } from './context';

type Named = Extract<Block, { label: string }>;

/** The fields of a form, whatever they stand in. What is in a repeater is a matter of its own. */
export const fieldsOf = (blocks: Block[]): Named[] => blocks.flatMap((block) => ('in' in block && block.is !== 'repeater' ? fieldsOf(block.in) : 'label' in block ? [block] : []));

const LONGEST = 60;
const cut = (text: string): string => (text.length > LONGEST ? `${text.slice(0, LONGEST - 1).trimEnd()}…` : text);

/** What a field holds, in words: a choice by what it is called. */
function wordsOf({ form, view }: OpenForm, block: Named, value: FieldValue | null | undefined): string {
  if (typeof value === 'boolean') return value ? 'Yes' : 'No';
  if (block.is === 'repeater') return Array.isArray(value) ? `${value.length} ${value.length === 1 ? 'row' : 'rows'}` : '';
  const options = 'options' in block && block.options !== undefined ? block.options : (view.state.options[block.name] ?? []);
  const called = (one: string) => (block.is === 'upload' ? view.files[one]?.name : (options.find((option) => option.value === one)?.label ?? form.labels.get(`${block.name} ${one}`))) ?? one;
  if (Array.isArray(value)) return cut(value.filter((one) => typeof one === 'string').map(called).join(', '));
  return typeof value === 'string' && value !== '' ? cut(called(value)) : '';
}

/** Beside a form of a row that is there: whose it is, and what saving it will change. */
export function Changes({ head, blocks }: { head: Head; blocks: Block[] }) {
  const open = useForm();
  const names = open.form.changed();
  const opened = open.form.opened(names);
  const fields = fieldsOf(blocks).filter(({ name }) => names.includes(name));
  return (
    <aside className="card changes" aria-label="What will change">
      <div className="whose">
        {head.picture !== undefined && <img src={head.picture} alt="" />}
        <strong>{head.title}</strong>
        {head.under !== undefined && <span>{head.under.text}</span>}
      </div>
      <div className="body">
        <h2>{fields.length === 0 ? 'Nothing changed yet' : 'What will change'}</h2>
        {fields.length === 0 ? (
          <p>Edits are listed here before you save.</p>
        ) : (
          <dl>
            {fields.map((block) => {
              const [was, is] = [wordsOf(open, block, opened[block.name]), wordsOf(open, block, open.view.values[block.name])];
              return (
                <div key={block.name}>
                  <dt>{block.label}</dt>
                  <dd>
                    {was !== '' && was !== is && <del>{was}</del>} {is === '' ? <span className="none">Empty</span> : <ins>{is}</ins>}
                  </dd>
                </div>
              );
            })}
          </dl>
        )}
      </div>
    </aside>
  );
}
