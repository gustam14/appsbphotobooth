"use strict";
/* Spawns the backend on a test port with a fresh DB, runs test-api.js, kills the server. */
const { spawn } = require("node:child_process");
const fs = require("node:fs");
const path = require("node:path");
(async () => {
  const dbPath = path.join(__dirname, "data", "booth.db");
  if (fs.existsSync(dbPath)) fs.unlinkSync(dbPath);
  const srv = spawn(process.execPath, ["server.js"], { cwd: __dirname, env: { ...process.env, PORT: "8787" }, stdio: "inherit" });
  try {
    for (let i = 0; i < 30; i++) { try { const r = await fetch("http://localhost:8787/api/v1/me"); if (r.status === 401) break; } catch (e) { await new Promise(r => setTimeout(r, 200)); } }
    const t = spawn(process.execPath, ["test-api.js"], { cwd: __dirname, stdio: "inherit" });
    const code = await new Promise(r => t.on("exit", r));
    process.exitCode = code;
  } finally { srv.kill("SIGTERM"); }
})();
