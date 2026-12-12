# Release verification

Use Windows, Git, Python 3.10+, Node.js with npm, Microsoft Edge and XAMPP with MariaDB utilities. Run from the project root in a Git checkout of the submitted revision. The application itself also runs from the source ZIP. For automated checks clone the repository so the runner can export the selected commit.

```powershell
npm install --prefix tests/main-functions
python -u tests/main-functions/run_tests.py --revision HEAD --output ../verification
```

For a custom XAMPP directory add `--xampp D:/xampp`. Run outside a production installation. The Python runner starts a disposable database on loopback, verifies its data directory, imports database.sql and initializes test accounts. Two local PHP processes serve an instrumented Git snapshot. Uncommitted application edits are excluded.

The register includes 20 main workflows, 23 browser checks, 19 additional checks and five PHP integration suites. All 67 must pass for exit code zero. The 25 requirements in the report have their own identifiers. TC-21 requires human verification. requirements.csv is a separate blank manual worksheet.

The timestamped output contains case-register.csv, case-results.json, core-coverage.json and a local database log. Coverage counts named functions entered in seven selected PHP modules. Revisit the 48-function baseline if those modules change. The GitHub workflow checks syntax only.
