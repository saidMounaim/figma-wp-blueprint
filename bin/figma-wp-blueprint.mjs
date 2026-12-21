#!/usr/bin/env node

// Installs the workflow files into a theme folder.
// .claude/skills is the single source; the Codex copy in .agents/skills is
// generated from it at install time.
import { createHash } from "node:crypto";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const { version } = JSON.parse(fs.readFileSync(path.join(ROOT, "package.json"), "utf8"));
const SKILL_DIRS = { claude: ".claude/skills", codex: ".agents/skills" };
const MANIFEST = "blueprint/.state/manifest.json";
const STATE_IGNORE = "backups/\nstaging/\nrun.json\nfigma/\n";
const CODEX_NOTE =
  "> **Codex:** invoke workflow skills with `$`, not `/`. Where these instructions\n" +
  "> say `/name`, run or tell the user to run `$name`.\n";

const USAGE = `figma-wp-blueprint ${version}

Usage: npx figma-wp-blueprint <command> [theme-folder] [options]

Commands:
  init      Copy the workflow files into the theme folder. Never overwrites.
  update    Refresh installed skills only. Edited skill files are backed up to
            blueprint/.state/backups/ first.

Options:
  --claude       Claude Code only
  --codex        Codex only
                 (init installs both by default; update uses what is installed)
  -h, --help     Show this help
  -v, --version  Show the version

The theme folder defaults to the current directory.`;

const hash = (content) => createHash("sha256").update(content).digest("hex");
const names = fs
  .readdirSync(path.join(ROOT, SKILL_DIRS.claude), { withFileTypes: true })
  .filter((entry) => entry.isDirectory())
  .map((entry) => entry.name);
const SKILL_PATH = new RegExp(`\\.claude/skills/(?=(?:${names.join("|")})/)`, "g");
const toCodexPaths = (text) => text.replace(SKILL_PATH, `${SKILL_DIRS.codex}/`);

function listFiles(relative) {
  return fs
    .readdirSync(path.join(ROOT, relative), { withFileTypes: true })
    .filter((entry) => entry.name !== ".DS_Store")
    .flatMap((entry) => {
      const child = `${relative}/${entry.name}`;
      return entry.isDirectory() ? listFiles(child) : [child];
    });
}

const read = (relative) => fs.readFileSync(path.join(ROOT, relative), "utf8");

function skillFiles(adapter) {
  const files = new Map();
  for (const source of listFiles(SKILL_DIRS.claude)) {
    const text = read(source);
    if (adapter === "claude") {
      files.set(source, text);
      continue;
    }
    const target = source.replace(SKILL_DIRS.claude, SKILL_DIRS.codex);
    if (!source.endsWith("/SKILL.md")) {
      files.set(target, toCodexPaths(text));
      continue;
    }
    const [, frontmatter, body] = text.match(/^(---\r?\n[\s\S]*?\r?\n---\r?\n)([\s\S]*)$/);
    files.set(target, `${frontmatter}\n${CODEX_NOTE}${toCodexPaths(body)}`);
    // Codex's equivalent of disable-model-invocation lives in openai.yaml.
    if (/^disable-model-invocation: true\r?$/m.test(frontmatter)) {
      files.set(
        `${path.posix.dirname(target)}/agents/openai.yaml`,
        "policy:\n  allow_implicit_invocation: false\n"
      );
    }
  }
  return files;
}

function projectFiles(adapters) {
  const files = new Map();
  const codexOnly = !adapters.includes("claude");
  const sources = ["AGENTS.md", ...listFiles("blueprint").filter((f) => !f.startsWith("blueprint/.state/"))];
  for (const source of sources) {
    files.set(source, codexOnly ? toCodexPaths(read(source)) : read(source));
  }
  if (!codexOnly) files.set("CLAUDE.md", read("CLAUDE.md"));
  files.set("blueprint/.state/.gitignore", STATE_IGNORE);
  return files;
}

function readManifest(target) {
  try {
    const { managedFiles } = JSON.parse(fs.readFileSync(path.join(target, MANIFEST), "utf8"));
    return managedFiles && typeof managedFiles === "object" ? managedFiles : {};
  } catch {
    return {};
  }
}

const installedAdapters = (target) =>
  Object.keys(SKILL_DIRS).filter((adapter) =>
    fs.existsSync(path.join(target, SKILL_DIRS[adapter], "doctor", "SKILL.md"))
  );

function write(target, relative, content) {
  const file = path.join(target, relative);
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.writeFileSync(file, content);
}

function install(target, files, managed, { overwrite }) {
  const result = { written: 0, kept: [], backedUp: [] };
  const stamp = new Date().toISOString().replace(/[:.]/g, "-");
  for (const [relative, content] of files) {
    const file = path.join(target, relative);
    const isSkill = Object.values(SKILL_DIRS).some((dir) => relative.startsWith(`${dir}/`));
    if (fs.existsSync(file)) {
      const current = fs.readFileSync(file);
      if (hash(current) === hash(content)) {
        if (isSkill) managed[relative] = hash(content);
        continue;
      }
      if (!overwrite) {
        result.kept.push(relative);
        continue;
      }
      if (hash(current) !== managed[relative]) {
        const backup = `blueprint/.state/backups/${stamp}/${relative}`;
        write(target, backup, current);
        result.backedUp.push(backup);
      }
    }
    write(target, relative, content);
    if (isSkill) managed[relative] = hash(content);
    result.written += 1;
  }
  return result;
}

function parseArgs(args) {
  const options = { command: null, target: null, adapters: [] };
  for (const arg of args) {
    if (arg === "-h" || arg === "--help") return { help: true };
    if (arg === "-v" || arg === "--version") return { showVersion: true };
    if (arg === "--claude" || arg === "--codex") options.adapters.push(arg.slice(2));
    else if (arg.startsWith("-")) throw new Error(`Unknown option: ${arg}`);
    else if (!options.command) options.command = arg;
    else if (!options.target) options.target = arg;
    else throw new Error(`Unexpected argument: ${arg}`);
  }
  return options;
}

function main() {
  const options = parseArgs(process.argv.slice(2));
  if (options.showVersion) return console.log(version);
  if (options.help || !options.command) return console.log(USAGE);
  if (!["init", "update"].includes(options.command)) {
    throw new Error(`Unknown command: ${options.command}. Run with --help.`);
  }

  const update = options.command === "update";
  const target = path.resolve(options.target || ".");
  if (!fs.existsSync(target) || !fs.statSync(target).isDirectory()) {
    throw new Error(`Theme folder not found: ${target}`);
  }

  const installed = installedAdapters(target);
  let adapters = options.adapters;
  if (!adapters.length) adapters = update ? installed : Object.keys(SKILL_DIRS);
  const missing = adapters.filter((adapter) => !installed.includes(adapter));
  if (update && (!adapters.length || missing.length)) {
    throw new Error(
      `${missing.length ? `Not installed here: ${missing.join(", ")}` : `No skills found in ${target}`}. Run init first.`
    );
  }

  const files = new Map(update ? [] : projectFiles(adapters));
  for (const adapter of adapters) {
    for (const [relative, content] of skillFiles(adapter)) files.set(relative, content);
  }

  const managed = readManifest(target);
  const result = install(target, files, managed, { overwrite: update });
  const manifest = { schemaVersion: 1, version, adapters: installedAdapters(target), managedFiles: managed };
  write(target, MANIFEST, `${JSON.stringify(manifest, null, 2)}\n`);

  console.log(`${update ? "Updated" : "Installed"} ${result.written} files in ${target}`);
  if (result.kept.length) {
    console.log(`\nKept ${result.kept.length} existing files that differ from this version:`);
    for (const file of result.kept) console.log(`  ${file}`);
    console.log("To refresh the skills, run update. Merge the other files by hand.");
  }
  if (result.backedUp.length) {
    console.log("\nBacked up files that were edited or not tracked by the installer:");
    for (const file of result.backedUp) console.log(`  ${file}`);
  }
  const next = update ? "doctor" : "onboard";
  console.log("\nNext, open the theme folder in:");
  if (adapters.includes("claude")) console.log(`  Claude Code and type /${next}`);
  if (adapters.includes("codex")) console.log(`  Codex and type $${next}`);
}

try {
  main();
} catch (error) {
  console.error(`Error: ${error.message}`);
  process.exitCode = 1;
}
