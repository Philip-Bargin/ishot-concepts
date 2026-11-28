// Plan §5.1: the prototype source must be byte-identical to the pinned commit before any capture.
// Re-pinned 2026-11-28 (Task 2.1b-C1): the pin is the current owner-approved prototype `eafae59`. The Phase 1
// approved baseline `50e60f4` stays the anchor: the diff between the two must be exactly RECONCILED_CHANGES
// (the owner-approved founder, photo and social-media content of 2026-11-25), so a later re-pin cannot pull
// in an unlisted change silently. See docs/visual-baseline-reconciliation.md.
import { spawnSync } from 'node:child_process';

export const PROTOTYPE_COMMIT = 'eafae59';
export const APPROVED_BASELINE_COMMIT = '50e60f4';
export const PROTOTYPE_PATHS = ['src', 'public', 'index.html', 'vite.config.js', 'design-system'];
/** Every prototype path that may differ between APPROVED_BASELINE_COMMIT and PROTOTYPE_COMMIT (git order). */
export const RECONCILED_CHANGES = Object.freeze([
  'public/images/founder-judah-lindah.jpeg',
  'public/images/opt/founder-judah-lindah-1600.webp',
  'public/images/opt/founder-judah-lindah-2400.webp',
  'public/images/opt/founder-judah-lindah-480.webp',
  'public/images/opt/founder-judah-lindah-960.webp',
  'src/assets.js',
  'src/components/Founder.jsx',
  'src/data.js',
  'src/pages/Home.jsx',
]);

const gitRun = (args) => spawnSync('git', args, { encoding: 'utf8' });

/** Returns a problem string, or null when the baseline-to-pin diff is exactly the allow-list. Fails closed. */
function reconciliationProblem(run) {
  const res = run(['diff', '--name-only', APPROVED_BASELINE_COMMIT, PROTOTYPE_COMMIT, '--', ...PROTOTYPE_PATHS]);
  if (res.status !== 0) {
    return `git diff --name-only ${APPROVED_BASELINE_COMMIT} ${PROTOTYPE_COMMIT} exited with ${res.status}, so the reconciled changes could not be verified`;
  }
  const changed = (res.stdout ?? '').split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
  const extra = changed.filter((p) => !RECONCILED_CHANGES.includes(p));
  const missing = RECONCILED_CHANGES.filter((p) => !changed.includes(p));
  if (!extra.length && !missing.length) return null;
  const lines = [`the diff ${APPROVED_BASELINE_COMMIT}..${PROTOTYPE_COMMIT} does not match the reconciled allow-list (RECONCILED_CHANGES):`];
  if (extra.length) lines.push(`  not in the allow-list:\n${extra.map((p) => `    ${p}`).join('\n')}`);
  if (missing.length) lines.push(`  in the allow-list but unchanged:\n${missing.map((p) => `    ${p}`).join('\n')}`);
  return lines.join('\n');
}

/** Returns { ok, message }. `run` is injectable for tests. Fails closed on tracked changes, untracked files, an unlisted reconciled change or git errors. */
export function checkPrototypeIntegrity(run = gitRun) {
  const diff = run(['diff', '--quiet', PROTOTYPE_COMMIT, '--', ...PROTOTYPE_PATHS]);
  const others = run(['ls-files', '--others', '--exclude-standard', '--', ...PROTOTYPE_PATHS]);
  const untracked = (others.stdout ?? '').trim();
  const problems = [];
  if (diff.status !== 0) {
    const detail =
      diff.status === 1
        ? run(['diff', '--stat', PROTOTYPE_COMMIT, '--', ...PROTOTYPE_PATHS]).stdout ?? ''
        : `git diff exited with ${diff.status}`;
    problems.push(`tracked files differ from commit ${PROTOTYPE_COMMIT}:\n${detail}`);
  }
  if (others.status !== 0) {
    problems.push(`git ls-files exited with ${others.status}, so untracked files could not be ruled out`);
  } else if (untracked) {
    problems.push(`untracked files exist under the prototype paths:\n${untracked}`);
  }
  const reconcile = reconciliationProblem(run);
  if (reconcile) problems.push(reconcile);
  if (!problems.length) {
    return {
      ok: true,
      message: `Prototype matches ${PROTOTYPE_COMMIT} (${RECONCILED_CHANGES.length} reconciled changes from ${APPROVED_BASELINE_COMMIT}).`,
    };
  }
  return {
    ok: false,
    message:
      `Prototype integrity check failed (${PROTOTYPE_PATHS.join(', ')}).\n${problems.join('\n')}\n` +
      'The visual reference is only valid for the approved prototype. Revert or remove these and run again.',
  };
}

export function assertPrototypeIntegrity(run) {
  const result = checkPrototypeIntegrity(run);
  if (!result.ok) throw new Error(result.message);
  return result;
}
