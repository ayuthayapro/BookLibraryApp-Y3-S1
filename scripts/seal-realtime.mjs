import { createRealtime, rawSql } from "@neon/realtime/server";

const databaseUrl = process.env.DATABASE_URL;
const secret = process.env.NEON_REALTIME_SECRET;

if (!databaseUrl || !secret) {
  console.error("Missing DATABASE_URL or NEON_REALTIME_SECRET");
  process.exit(1);
}

const dbName = new URL(databaseUrl).pathname.replace(/^\//, "") || "neondb";
const realtime = createRealtime({ secret, db: dbName });

const payloadRaw = process.argv[2] || "{}";
const { sql, params = [] } = JSON.parse(payloadRaw);

if (!sql) {
  console.error("Missing sql");
  process.exit(1);
}

const sealed = await realtime.seal({
  query: rawSql(sql, params),
});

process.stdout.write(JSON.stringify(sealed));
