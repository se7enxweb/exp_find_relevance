# Contributing

Thank you for helping. Issues and pull requests are welcome at <https://github.com/se7enxweb/exp_find_relevance>.

- Code must run on PHP 7.4 to 8.6: no constructor promotion, union types, `match`, enums, `readonly`,
  nullsafe operator or named arguments. Lint with `php -l` on 7.4 and on the newest PHP you have.
- Follow the Exponential legacy style of the existing classes (`expFindRelevance*`, one class per file,
  file name = lower-case class name, `eZINI`, `eZDebug`).
- Every setting is documented in `settings/exp_find_relevance.ini` where it is defined.
- Templates have no `<style>` blocks or `style=""` attributes; CSS goes in `design/standard/stylesheets/`.
- Run the tests before you send a change: `php tests/run.php` (no kernel, database or Solr needed).
- Commit messages start with `Added:`, `Updated:`, `Removed:` or `Renamed:` and say what changed and why.
- By contributing you agree that your work is licensed under the GNU GPL v2.0 or any later version.
