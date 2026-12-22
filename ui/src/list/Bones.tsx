/** The shape of a list that is on its way. */
export function Bones({ rows, tools = false }: { rows: number; tools?: boolean }) {
  return (
    <div role="status">
      <span className="sr-only">Loading</span>
      {tools && (
        <div className="tools">
          <span className="bone tool" />
        </div>
      )}
      <div className="rows">
        {Array.from({ length: rows + 1 }, (_, row) => (
          <div key={row} className="waiting">
            {[0, 1, 2, 3, 4].map((cell) => (
              <span key={cell} className="bone" />
            ))}
          </div>
        ))}
      </div>
    </div>
  );
}
