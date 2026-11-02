# Project instructions

## Code discovery
Prefer codebase-memory-mcp for code discovery: search_graph, trace_path, get_code_snippet, query_graph, search_code, get_architecture. Index first if needed. If unavailable or insufficient, document the limitation and use filesystem discovery. Read files before editing.

## Task workflow and Git
Read task/README.md, the current task prompt, and prerequisite results. Execute only the requested task. Preserve unrelated changes.
The user explicitly requests one local Git commit after each task. This supersedes older chat prompts saying not to commit. Run relevant checks, review the diff, stage only task-related files, create a descriptive `task NN: ...` commit, and report its hash in the final response. If incomplete, state that in the commit message and result. Do not fabricate earlier task commits, amend existing history, reset user work, or push without separate authorization.
Never commit .env, real credentials, keys, database dumps, node_modules, generated bundles, or local runtime state. Retain .env.example with placeholders only. Record test limitations honestly in task/results/NN.md.
