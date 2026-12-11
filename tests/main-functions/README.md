# Main function automated tests

Requirements: Windows, Python 3.9 or later, Git, Node.js with npm, Microsoft Edge, and XAMPP with PHP and the MariaDB utilities. From the repository root, open PowerShell in tests/main-functions.

1. Install the pinned browser driver with npm install.
2. Use the enclosing Git checkout as the assessment source.
3. Run: py run_tests.py --repo ../..
4. For a different XAMPP location, add --xampp D:\xampp. To select a different Git revision, add --revision followed by its commit. By default the runner tests e65321b.

The Python entry point imports the schema into a separate, temporary MariaDB instance, creates a test administrator, instruments an isolated Git snapshot, and runs MF-01 through MF-20. The included JavaScript helper uses Playwright, authenticated PHP requests, and SQL assertions. All names and address fixtures are synthetic. Keep the helper beside run_tests.py.

Each run writes a timestamped folder under test-results containing case-register.csv, case-results.json, core-coverage.json and database.log. Exit status 0 means all 20 cases passed. A failing case or setup error gives a nonzero exit. Coverage measures named function entries in seven selected core modules, separate from the acceptance pass rate.
