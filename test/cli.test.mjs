import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { createHash } from "node:crypto";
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
  assert.match(read("blueprint/.state/.gitignore"), /backups\//);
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

// Projects from before the stack setting have no "stack" key, so these defaults must match the skills.
test("init ships the default stack and the native field engine", (t) => {
  const dir = temp(t);
  ok("init", dir);
  const config = JSON.parse(fs.readFileSync(path.join(dir, "blueprint/config.json"), "utf8"));
  assert.deepEqual(config.stack, { fields: "acf-pro", styling: "css" });
  for (const root of [".claude", ".agents"]) {
    for (const file of ["fields.php", "fields.js", "fields.css"]) {
      assert.ok(fs.existsSync(path.join(dir, root, "skills/fields/assets", file)), `${root} ${file}`);
    }
  }
});

const hasPhp = spawnSync("php", ["-v"]).status === 0;
test("the native field engine is valid PHP once placeholders are replaced", { skip: !hasPhp }, (t) => {
  const source = fs.readFileSync(new URL("../.claude/skills/fields/assets/fields.php", import.meta.url), "utf8");
  const file = path.join(temp(t), "fields.php");
  fs.writeFileSync(
    file,
    source.replaceAll("{prefix}", "acme").replaceAll("{PREFIX}", "ACME").replaceAll("{text-domain}", "acme")
  );
  const lint = spawnSync("php", ["-l", file], { encoding: "utf8" });
  assert.equal(lint.status, 0, lint.stdout + lint.stderr);
});

test("Codex-only install has no paths to missing Claude skills", (t) => {
  const dir = temp(t);
  ok("init", dir, "--codex");
  assert.ok(!fs.existsSync(path.join(dir, ".claude")));
  assert.ok(!fs.existsSync(path.join(dir, "CLAUDE.md")));
  assert.match(fs.readFileSync(path.join(dir, "AGENTS.md"), "utf8"), /node \.agents\/skills\/figma\/scripts/);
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

test("update removes retired skill files and keeps the user's own skills", (t) => {
  const dir = temp(t);
  ok("init", dir, "--claude");
  const skills = path.join(dir, ".claude/skills");
  const add = (relative, content) => {
    fs.mkdirSync(path.dirname(path.join(skills, relative)), { recursive: true });
    fs.writeFileSync(path.join(skills, relative), content);
  };
  const manifestPath = path.join(dir, "blueprint/.state/manifest.json");
  const manifest = JSON.parse(fs.readFileSync(manifestPath, "utf8"));
  const sha = (text) => createHash("sha256").update(text).digest("hex");
  add("doctor/SKILL.md", "old");
  add("doctor/scripts/run-state.mjs", "edited by the user");
  add("complete/reference/old.md", "old");
  add("mine/SKILL.md", "my own skill");
  fs.writeFileSync(path.join(dir, "outside.md"), "outside");
  Object.assign(manifest.managedFiles, {
    ".claude/skills/doctor/SKILL.md": sha("old"),
    ".claude/skills/doctor/scripts/run-state.mjs": sha("shipped"),
    ".claude/skills/complete/reference/old.md": sha("old"),
    ".claude/skills/gone/SKILL.md": sha("already deleted"),
    ".claude/skills/../../outside.md": sha("outside"),
  });
  fs.writeFileSync(manifestPath, JSON.stringify(manifest));

  assert.match(ok("update", dir), /Removed 3 skill files/);
  assert.ok(!fs.existsSync(path.join(skills, "doctor")));
  assert.ok(!fs.existsSync(path.join(skills, "complete/reference/old.md")));
  assert.ok(fs.existsSync(path.join(skills, "complete/SKILL.md")));
  assert.equal(fs.readFileSync(path.join(skills, "mine/SKILL.md"), "utf8"), "my own skill");
  assert.ok(fs.existsSync(path.join(dir, "outside.md")));
  const backups = path.join(dir, "blueprint/.state/backups");
  const [stamp] = fs.readdirSync(backups);
  assert.equal(
    fs.readFileSync(path.join(backups, stamp, ".claude/skills/doctor/scripts/run-state.mjs"), "utf8"),
    "edited by the user"
  );
  assert.ok(!fs.existsSync(path.join(backups, stamp, ".claude/skills/doctor/SKILL.md")));
  const managed = Object.keys(JSON.parse(fs.readFileSync(manifestPath, "utf8")).managedFiles);
  assert.ok(!managed.some((file) => /doctor|gone|old\.md/.test(file)));
});

// Skills point at each other by relative path and by command name.
test("skills only reference files and commands that exist", () => {
  const root = fileURLToPath(new URL("..", import.meta.url));
  const files = (dir) =>
    fs.readdirSync(path.join(root, dir), { withFileTypes: true }).flatMap((entry) => {
      const child = `${dir}/${entry.name}`;
      return entry.isDirectory() ? files(child) : [child];
    });
  const docs = [...files(".claude/skills"), ...files("blueprint"), "AGENTS.md", "README.md", "docs/index.html", "docs/guide/index.html"]
    .filter((file) => /\.(md|html)$/.test(file) && !file.startsWith("blueprint/.state/"));
  const retired = /(?<![\w.-])[/$](?:doctor|overview|brief|explore|debug|rollback)(?![\w/-])/;
  for (const file of docs) {
    const text = fs.readFileSync(path.join(root, file), "utf8");
    if (file !== "README.md") assert.doesNotMatch(text, retired, file);
    if (!file.startsWith(".claude/")) continue;
    const skill = path.join(root, file.split("/").slice(0, 3).join("/"));
    for (const [, link] of text.matchAll(/`((?:\.\.\/|reference\/)[\w./-]+\.md)`/g)) {
      const found = [path.dirname(path.join(root, file)), skill].some((base) => fs.existsSync(path.join(base, link)));
      assert.ok(found, `${file} -> ${link}`);
    }
  }
});

test("bad input fails without writing", (t) => {
  const dir = temp(t);
  assert.equal(run("update", dir).status, 1);
  assert.equal(run("init", dir, "--nope").status, 1);
  assert.deepEqual(fs.readdirSync(dir), []);
});
