import { useEffect, useRef } from 'react';
import { RowContext, useField, useForm, useHidden } from '../form/context';
import { numberOf } from '../form/live';
import { MarkOf } from '../Marks';
import type { RepeaterBlock } from '../protocol';
import { Blocks, Grid } from './Blocks';
import { Labelled } from './Inputs';

/** Rows of fields, of which there can be more and fewer. */
export function Repeater({ block }: { block: RepeaterBlock }) {
  const field = useField(block);
  const { form } = useForm();
  const box = useRef<HTMLDivElement>(null);
  /** Where the focus goes once the rows are drawn anew: into a new row, or to what stands where one was. */
  const next = useRef<string | null>(null);
  useEffect(() => {
    if (next.current === null) return;
    box.current?.querySelector<HTMLElement>(next.current)?.focus();
    next.current = null;
  });
  if (useHidden(block.id)) return null;
  const items = form.itemsOf(block.name);
  const isLeast = block.min !== undefined && items.length <= block.min;
  const isMost = block.max !== undefined && items.length >= block.max;
  const add = () => {
    if (isMost) return;
    const number = form.addRow(block.name, block.start);
    next.current = `[data-row="${number}"] :is(input:not([type=file]), textarea, select)`;
  };
  const remove = (index: number) => {
    if (isLeast) return;
    form.removeRow(block.name, index);
    const after = items[index + 1] ?? items[index - 1];
    next.current = after === undefined ? '.add' : `[data-row="${numberOf(after, items.indexOf(after))}"] .remove`;
  };
  const isSimple = block.simple === true;
  return (
    <Labelled block={block} field={field} isGroup foot={isMost && <small>At most {block.max}.</small>}>
      <div ref={box} className={`repeater ${isSimple ? 'simple' : ''}`}>
        {items.length > 0 && (
          <div className="rows-of-fields">
            {items.map((item, index) => {
              const number = numberOf(item, index);
              return (
                <div key={number} data-row={number} role="group" aria-label={`${block.label}, row ${index + 1} of ${items.length}`}>
                  <RowContext value={{ repeater: block.name, index, number, values: item.values }}>
                    <Grid columns={isSimple ? 1 : (block.columns ?? 1)}>
                      <Blocks blocks={block.in} />
                    </Grid>
                  </RowContext>
                  <button type="button" className="plain red remove" aria-disabled={isLeast} aria-label={`Remove row ${index + 1}`} data-tip={isLeast ? `At least ${block.min} must stay` : 'Remove'} onClick={() => remove(index)}>
                    <MarkOf mark="trash" />
                  </button>
                </div>
              );
            })}
          </div>
        )}
        <button type="button" className="button add" aria-disabled={isMost} onClick={add}>
          <MarkOf mark="plus" />
          {block.add}
        </button>
      </div>
    </Labelled>
  );
}
