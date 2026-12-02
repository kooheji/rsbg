const assert = require("node:assert/strict");
const fs = require("node:fs");
const { test } = require("node:test");
const vm = require("node:vm");

const context = vm.createContext({
  URL,
  window: { location: { href: "https://example.com/sub/rsbg/index.html" } }
});
vm.runInContext(fs.readFileSync("banner.js", "utf8"), context);
const { validPlayer, parseHiscores, siteBase } = context;
const rows = count => Array.from({ length: count }, (_, i) => `-1,${i},${i * 10}`).join("\r\n");

test("validates player names before any lookup", () => {
  for (const name of ["A", "Alice 27", "a-B_c", "123456789012"]) assert.ok(validPlayer(name));
  for (const name of ["", "_ -", "too-long-name", "<a>", "a\nb", "欧阳"]) assert.ok(!validPlayer(name));
});

test("maps the RS3 and OSRS CSV skill rows without including activity rows", () => {
  const rs3 = parseHiscores(rows(30) + "\n1,2", "rs3");
  const osrs = parseHiscores(rows(25) + "\n1,2", "osrs");
  assert.equal(rs3.length, 30);
  assert.equal(rs3[4].name, "Constitution");
  assert.equal(rs3.at(-1).name, "Necromancy");
  assert.equal(rs3.at(-1).level, 29);
  assert.equal(osrs.length, 25);
  assert.equal(osrs[4].name, "Hitpoints");
  assert.equal(osrs.at(-1).name, "Sailing");
  assert.equal(osrs.at(-1).level, 24);
});

test("handles unranked skills and rejects incomplete or malformed data", () => {
  const partial = parseHiscores(rows(24) + "\n-1,-1,-1", "osrs");
  assert.equal(partial.at(-1).level, null);
  assert.equal(partial.at(-1).xp, null);
  assert.throws(() => parseHiscores(rows(24), "osrs"), /incomplete/);
  assert.throws(() => parseHiscores("<html>Unavailable</html>", "rs3"), /incomplete/);
});

test("uses the actual installation directory for self-hosted embed URLs", () => {
  assert.equal(siteBase().href, "https://example.com/sub/rsbg/");
  context.window.RSBG_CONFIG = { SITE_URL: "https://example.org/other" };
  assert.equal(siteBase().href, "https://example.org/other/");
});
