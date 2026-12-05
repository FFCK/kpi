/**
 * In-memory stand-in for the Dexie database of utils/db.ts, limited to the calls the composables and stores make.
 * Each table keeps its rows in a Map keyed by its primary key; `where(index).equals|below` filters on any field.
 */
type Row = Record<string, unknown>

export class FakeTable {
  readonly rows = new Map<unknown, Row>()
  private nextId = 1

  constructor(private readonly key: string, private readonly autoIncrement = false) {}

  private keyOf(row: Row): unknown {
    if (this.autoIncrement && row[this.key] === undefined) row[this.key] = this.nextId++
    return row[this.key]
  }

  async toArray() { return [...this.rows.values()] }
  async get(id: unknown) { return this.rows.get(id) }
  async put(row: Row) { this.rows.set(this.keyOf(row), row) }
  async add(row: Row) {
    const id = this.keyOf(row)
    if (this.rows.has(id)) throw new Error(`ConstraintError: ${String(id)}`)
    this.rows.set(id, row)
  }

  async bulkAdd(rows: Row[]) { for (const row of rows) await this.add(row) }
  async delete(id: unknown) { this.rows.delete(id) }
  async clear() { this.rows.clear() }

  where(field: string) {
    const select = (keep: (row: Row) => boolean) => ({
      toArray: async () => [...this.rows.values()].filter(keep),
      delete: async () => {
        for (const [id, row] of this.rows) if (keep(row)) this.rows.delete(id)
      },
    })
    return {
      equals: (value: unknown) => select(row => row[field] === value),
      below: (value: number) => select(row => (row[field] as number) < value),
    }
  }
}

export const createFakeDb = () => ({
  preferences: new FakeTable('id'),
  games: new FakeTable('eventId'),
  charts: new FakeTable('id', true),
  stars: new FakeTable('id'),
})

export type FakeDb = ReturnType<typeof createFakeDb>

/** Empties every table, so that each test starts from a blank database. */
export const resetFakeDb = (db: FakeDb) => Object.values(db).forEach(table => table.rows.clear())
