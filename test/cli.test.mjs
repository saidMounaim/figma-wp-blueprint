import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import { test } from "node:test";
import { fileURLToPath } from "node:url";

const CLI = fileURLToPath(new URL("../bin/figma-wp-blueprint.mjs", import.meta.url));
const temp = (t) => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), "fwb-"));
  t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
  return dir;
};
const run = (...args) => spawnSync(process.execPath, [CLI, ...args], { encoding: "utf8" });
const ok = (...args) => {
  const result = run(...args);
  assert.equal(result.status, 0, result.stderr);
  return result.stdout;
};

test("init installs both tools by default", (t) => {
  const dir = temp(t);
  ok("init", dir);
  const read = (file) => fs.readFileSync(path.join(dir, file), "utf8");
  const skills = fs.readdirSync(path.join(dir, ".claude/skills")).sort();
  assert.deepEqual(fs.readdirSync(path.join(dir, ".agents/skills")).sort(), skills);
  assert.ok(fs.existsSync(path.join(dir, "CLAUDE.md")));
  assert.match(read("blueprint/.state/.gitignore"), /run\.json/);
  assert.deepEqual(JSON.parse(read("blueprint/.state/manifest.json")).adapters, ["claude", "codex"]);
  for (const name of skills) {
    const source = read(`.claude/skills/${name}/SKILL.md`);
    const manual = source.includes("disable-model-invocation: true");
    assert.equal(fs.existsSync(path.join(dir, `.agents/skills/${name}/agents/openai.yaml`)), manual, name);
    // An unquoted ": " is invalid in strict YAML parsers.
    assert.doesNotMatch(source.match(/^description: (.*)$/m)[1], /^[^"'].*: /, name);
  }
  const codexFigma = read(".agents/skills/figma/SKILL.md");
  assert.match(codexFigma, /\.agents\/skills\/figma\/scripts/);
  assert.doesNotMatch(codexFigma, /\.claude\/skills\/figma/);
});

test("Codex-only install has no paths to missing Claude skills", (t) => {
  const dir = temp(t);
  ok("init", dir, "--codex");
  assert.ok(!fs.existsSync(path.join(dir, ".claude")));
  assert.ok(!fs.existsSync(path.join(dir, "CLAUDE.md")));
  assert.match(fs.readFileSync(path.join(dir, "AGENTS.md"), "utf8"), /node \.agents\/skills\/doctor\/scripts/);
});

test("init keeps existing files", (t) => {
  const dir = temp(t);
  fs.writeFileSync(path.join(dir, "AGENTS.md"), "mine");
  assert.match(ok("init", dir, "--claude"), /AGENTS\.md/);
  assert.equal(fs.readFileSync(path.join(dir, "AGENTS.md"), "utf8"), "mine");
});

test("update refreshes skills, backs up edits, and leaves project files alone", (t) => {
  const dir = temp(t);
  ok("init", dir, "--claude");
  const skill = path.join(dir, ".claude/skills/acf/SKILL.md");
  const original = fs.readFileSync(skill, "utf8");
  fs.writeFileSync(skill, "edited");
  fs.writeFileSync(path.join(dir, "blueprint/build-plan.md"), "my plan");
  ok("update", dir);
  assert.equal(fs.readFileSync(skill, "utf8"), original);
  assert.equal(fs.readFileSync(path.join(dir, "blueprint/build-plan.md"), "utf8"), "my plan");
  assert.ok(!fs.existsSync(path.join(dir, ".agents")));
  const backups = path.join(dir, "blueprint/.state/backups");
  const [stamp] = fs.readdirSync(backups);
  assert.equal(fs.readFileSync(path.join(backups, stamp, ".claude/skills/acf/SKILL.md"), "utf8"), "edited");
});

test("bad input fails without writing", (t) => {
  const dir = temp(t);
  assert.equal(run("update", dir).status, 1);
  assert.equal(run("init", dir, "--nope").status, 1);
  assert.deepEqual(fs.readdirSync(dir), []);
});
