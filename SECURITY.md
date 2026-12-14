# Security policy

## Reporting a vulnerability

Please report security problems **privately**, not in a public issue:

- GitHub: <https://github.com/se7enxweb/exp_find_relevance/security/advisories/new> (private vulnerability report), or
- email: info@se7enx.com, subject starting with `[exp_find_relevance security]`.

Include the version, a description, steps to reproduce and the impact you see. You do not need a full exploit.

## What happens next

| Step | Target time |
|---|---|
| Acknowledgement of your report | 3 working days |
| First assessment (confirmed or not, severity) | 10 working days |
| Fix released for a confirmed high or critical issue | 30 days |
| Fix released for a confirmed low or medium issue | next regular release, at most 90 days |

A fix is published as a new version (never by changing an existing tag) together with a GitHub security advisory.

## Supported versions

| Version | Security fixes |
|---|---|
| 1.x (latest minor) | Yes |

## Scope notes

- The explain view needs the policy `exp_find_relevance/explain`; give it to administrators and search editors only.
  It shows Solr's score explanation, which includes indexed field names and terms.
- Field names from the settings are reduced to letters, digits and underscores before they reach Solr; the search
  text is sent as a parameter value, never spliced into local parameters.
- The client only reads (`/select`); it never sends updates to Solr.
