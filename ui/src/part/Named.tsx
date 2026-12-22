/** What a card is called, with a sentence about it when it has one. */
export function Named({ id, title, text }: { id: string; title: string | undefined; text: string | undefined }) {
  if (text === undefined) return <h2 id={id}>{title}</h2>;
  return (
    <div className="named">
      <h2 id={id}>{title}</h2>
      <p>{text}</p>
    </div>
  );
}
