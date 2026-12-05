# Credit-note list: focused security review

Source reviewed: `cc8eac75080592be41e190204fd4238e538bdb39`. The previous individual review decisions are retained. This review rebinds only entries whose source, dependency or evidence changed in this branch; all other inputs of those entries were compared against their existing Git hashes.

The sales list constructs fixed elements with jQuery, assigns document identifiers and URLs with DOM attribute APIs, and uses `.text()` for action labels. The new disclosure contains only fixed labels and preserves the existing delegated handlers and permission checks. Customer, number and other displayed fields remain escaped by the DataTables text renderer. The document filter uses bound SQL parameters, validates dates, and chooses the table from a fixed allowlist. The footer adds a hash-derived cache parameter, not request-derived content. The changed tests add assertions without changing the earlier test cases.

The complete reports from GitHub Actions run `47584892089` were evaluated against the updated exact-source candidate: Semgrep 258 findings, all matched to existing individual reviews, and full CodeQL JavaScript 12 findings, all matched. There were no unmatched findings. This does not establish that the application is free of vulnerabilities. PHP, Node, desktop and mobile browser tests are recorded in the pull request.
