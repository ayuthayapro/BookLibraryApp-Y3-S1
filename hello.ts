import { attachDatabasePool } from "@neon/functions";
import { Pool } from "pg";

const pool = new Pool({
  connectionString: process.env.DATABASE_URL,
  max: 5,
});
attachDatabasePool(pool);

export default async function hello(request: Request): Promise<Response> {
  const url = new URL(request.url);

  if (url.pathname === "/health" || url.pathname === "/") {
    const { rows } = await pool.query<{
      database: string;
      server_time: string;
      book_count: string;
    }>(
      `SELECT current_database() AS database, NOW()::text AS server_time,
       (SELECT COUNT(*)::text FROM books) AS book_count`
    );

    return Response.json({
      ok: true,
      service: "neon-functions",
      branch: process.env.NEON_BRANCH ?? null,
      database: rows[0]?.database ?? null,
      server_time: rows[0]?.server_time ?? null,
      book_count: Number(rows[0]?.book_count ?? 0),
    });
  }

  return Response.json({ error: "Not found" }, { status: 404 });
}
