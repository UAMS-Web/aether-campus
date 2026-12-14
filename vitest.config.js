import { configDefaults, defineConfig } from 'vitest/config';

// Standalone Vitest config for the Node tests in `scripts/`, which read the workflow files.
// The add-on's PHP tests run under Pest, not here.
export default defineConfig({
    test: {
        // `.claude/worktrees/` holds full checkouts of other branches, each carrying its own copy
        // of every test file; without the exclude the primary collects them all.
        include: ['scripts/**/*.test.mjs'],
        exclude: [...configDefaults.exclude, '.claude/worktrees/**'],
        environment: 'node',
    },
});
