import { use, useEffect, useRef, useState, type DragEvent } from 'react';
import { saysPlace } from '../act/doing';
import { said, upload } from '../api';
import { listOf, RowContext, useField, useForm, useHidden } from '../form/context';
import { whose } from '../form/live';
import { MarkOf } from '../Marks';
import type { File as Sent, UploadBlock } from '../protocol';
import { Cutter, type Source } from './Cutter';
import { Labelled } from './Inputs';
import { kindOf } from '../parts/cut';

export function sizeOf(bytes: number): string {
  const units = ['bytes', 'KB', 'MB', 'GB'];
  let size = bytes;
  let unit = 0;
  while (size >= 1024 && unit < units.length - 1) {
    size /= 1024;
    unit++;
  }
  return `${unit === 0 || size >= 100 ? Math.round(size) : Number(size.toFixed(1))} ${units[unit]}`;
}

/** What another site sent may be shown, but no browser lets it be read again. */
const isOurs = (address: string): boolean => address.startsWith('data:') || new URL(address, document.baseURI).origin === location.origin;

/** "image/png" as people call it. */
const nameOfKind = (type: string): string => type.replace(/^[a-z]+\/(x-|vnd\.)?/, '').replace(/^\*$/, 'any').replace('jpeg', 'jpg').replace(/^\./, '').replace(/\+.*/, '').toUpperCase();

interface Sending {
  file: File;
  part: number;
  error: string | null;
  /** Whether sending the same again may do better. */
  again: boolean;
}

export function Upload({ block }: { block: UploadBlock }) {
  const field = useField(block);
  const { form, view } = useForm();
  const isAlone = use(RowContext) === null;
  const [sending, setSending] = useState<Sending | null>(null);
  const [isOver, setOver] = useState(false);
  const stop = useRef<AbortController>(undefined);
  const input = useRef<HTMLInputElement>(null);
  const [cutting, setCutting] = useState<Source | null>(null);
  /** The picture as it was chosen, so that it can be cut otherwise than it was. */
  const chosenFile = useRef<{ id: string; file: File } | null>(null);
  const uncut = useRef<File | null>(null);
  /** What is read out once a file has arrived. */
  const word = useRef('');
  const { id: place } = field;
  useEffect(
    () => () => {
      stop.current?.abort();
      form.misses(place, false);
    },
    [form, place],
  );
  useEffect(() => {
    // A file dropped beside the field would open in place of the panel, and what was written would be gone.
    const not = (event: Event) => event.preventDefault();
    window.addEventListener('dragover', not);
    window.addEventListener('drop', not);
    return () => {
      window.removeEventListener('dragover', not);
      window.removeEventListener('drop', not);
    };
  }, []);
  if (useHidden(block.id)) return null;

  const [id] = listOf(field.value);
  const file: Sent | undefined = id === undefined ? undefined : view.files[id];
  const [firstId] = isAlone ? listOf(form.start.values[block.name]) : [];
  const first = firstId === undefined || firstId === id ? undefined : view.files[firstId];
  const isSending = sending !== null && sending.error === null;

  const send = (chosen: File) => {
    stop.current?.abort();
    form.misses(field.id, chosen.size > block.max || chosen.size === 0);
    if (chosen.size > block.max) {
      setSending({ file: chosen, part: 0, again: false, error: `It is ${sizeOf(chosen.size)}, and at most ${sizeOf(block.max)} are taken.` });
      return;
    }
    if (chosen.size === 0) {
      setSending({ file: chosen, part: 0, again: false, error: 'It is empty.' });
      return;
    }
    const asking = (stop.current = new AbortController());
    const { signal } = asking;
    setSending({ file: chosen, part: 0, error: null, again: false });
    const body = new FormData();
    for (const [name, value] of Object.entries(saysPlace(whose(form.start)))) body.append(name, value);
    body.append('field', field.name);
    body.append('file', chosen);
    const progress = (part: number) => signal.aborted || setSending((now) => (now === null ? null : { ...now, part }));
    form.arrives(
      field.id,
      upload<Sent>('/files', body, { signal, progress }).then(
        (sent) => {
          if (signal.aborted) return true;
          field.arrived(sent);
          if (uncut.current !== null) chosenFile.current = { id: sent.id, file: uncut.current };
          word.current = `${sent.name} has arrived`;
          setSending(null);
          return true;
        },
        (failure: unknown) => {
          // One that was taken away is missed by nobody.
          if (signal.aborted) return true;
          setSending({ file: chosen, part: 0, error: said(failure), again: (failure as { passing?: boolean }).passing === true });
          return false;
        },
      ),
    );
  };
  /** One of a fixed shape is cut before it is sent, and any other can be afterwards. */
  const take = (chosen: File) => {
    uncut.current = chosen;
    if (typeof block.cut === 'object' && kindOf(chosen) !== null && chosen.size > 0) setCutting({ file: chosen });
    else send(chosen);
  };
  const original = chosenFile.current !== null && chosenFile.current.id === id ? chosenFile.current.file : null;
  const source: Source | null =
    block.cut === undefined || file === undefined
      ? null
      : original !== null
        ? kindOf(original) === null ? null : { file: original }
        : file.image !== undefined && kindOf(file) !== null && isOurs(file.image)
          ? { name: file.name, address: file.image }
          : null;
  const drop = (event: DragEvent) => {
    event.preventDefault();
    setOver(false);
    const [dropped] = event.dataTransfer.files;
    if (dropped !== undefined) take(dropped);
  };
  const choose = () => input.current?.click();
  const cancel = () => {
    stop.current?.abort();
    form.misses(field.id, false);
    setSending(null);
    input.current?.focus();
  };
  const limits = [block.accept?.map(nameOfKind).filter((kind) => kind !== 'ANY').join(', '), `up to ${sizeOf(block.max)}`.replaceAll(' ', '\u00a0')].filter(Boolean).join(', ');
  return (
    <Labelled block={block} field={field} isGroup>
      <div
        data-file={field.id}
        className={`upload ${isOver ? 'over' : ''} ${file === undefined && sending === null ? 'empty' : ''}`}
        onDragEnter={(event) => event.dataTransfer.types.includes('Files') && setOver(true)}
        onDragOver={(event) => event.preventDefault()}
        onDragLeave={(event) => event.currentTarget.contains(event.relatedTarget as Node | null) || setOver(false)}
        onDrop={drop}
      >
        {sending !== null ? (
          <div className="file">
            <MarkOf mark={sending.error === null ? 'file' : 'warning'} />
            <div>
              <span className="name">{sending.file.name}</span>
              {sending.error === null ? (
                <progress max={1} value={sending.part} aria-label={`Sending ${sending.file.name}`} />
              ) : (
                <span className="wrong" role="alert">
                  {sending.error}
                </span>
              )}
            </div>
            {sending.again && (
              <button type="button" className="button small" onClick={() => send(sending.file)}>
                Try again
              </button>
            )}
            <button type="button" className="plain" aria-label={isSending ? 'Stop sending' : 'Close the message'} onClick={cancel}>
              <MarkOf mark="close" />
            </button>
          </div>
        ) : (
          file !== undefined && (
            <>
              {file.image !== undefined && <img src={file.image} alt={`Preview of ${file.name}`} />}
              <div className="file">
                {file.image === undefined && <MarkOf mark="file" />}
                <div>
                  <span className="name">{file.name}</span>
                  {file.size !== undefined && <span className="muted">{sizeOf(file.size)}</span>}
                </div>
                <div className="does">
                  {source !== null && (
                    <button type="button" className="button small" aria-haspopup="dialog" onClick={() => setCutting(source)}>
                      Cut
                    </button>
                  )}
                  <button type="button" className="button small" onClick={choose}>
                    Replace
                  </button>
                  {block.kept !== true && (
                    <button
                      type="button"
                      className="plain red"
                      aria-label={`Remove ${file.name}`}
                      data-tip="Remove"
                      onClick={() => {
                        field.change([]);
                        input.current?.focus();
                      }}
                    >
                      <MarkOf mark="trash" />
                    </button>
                  )}
                </div>
              </div>
            </>
          )
        )}
        {/* It is there in every state, so that whoever stands on it stays on it. */}
        <label className={file === undefined && (sending === null || sending.error !== null) ? 'drop' : 'sr-only'}>
          <input
            ref={input}
            id={field.id}
            type="file"
            className="sr-only"
            accept={block.accept?.join(',')}
            aria-describedby={field.attributes['aria-describedby']}
            aria-invalid={field.attributes['aria-invalid']}
            tabIndex={file === undefined && !isSending ? 0 : -1}
            onChange={(event) => {
              const [chosen] = event.target.files ?? [];
              // The same file can be chosen again after it was refused.
              event.target.value = '';
              if (chosen !== undefined) take(chosen);
            }}
          />
          <MarkOf mark="upload" />
          <span>
            <b>Choose {block.image === true ? 'a picture' : 'a file'}</b> <span className="mouse">or drop it here</span>
          </span>
          <small>{limits}</small>
        </label>
        <span className="sr-only" role="status">
          {isSending ? '' : word.current}
        </span>
      </div>
      {first !== undefined && !isSending && (
        <button
          type="button"
          className="link undo"
          onClick={() => {
            form.misses(field.id, false);
            setSending(null);
            field.change([first.id]);
          }}
        >
          Keep {first.name} after all
        </button>
      )}
      {cutting !== null && (
        <Cutter
          source={cutting}
          shape={typeof block.cut === 'object' ? block.cut : null}
          done={(cut) => {
            setCutting(null);
            send(cut);
          }}
          close={() => setCutting(null)}
        />
      )}
    </Labelled>
  );
}
