# Changelog

## 1.0.0

- Added: named relevance profiles in `exp_find_relevance.ini` (recency decay with half-life and floor, phrase and
  exact title boosts, class boosts, absolute and relative minimum score).
- Added: ezfind extended attribute filter `exp_relevance` for `fetch( 'ezfind', 'search' )`.
- Added: search engine plugin `expFindRelevanceSolr` that applies a profile to `content/search`.
- Added: fetch functions `profiles`, `parameters` and `search`.
- Added: explain view `/exp_find_relevance/explain` and `bin/php/explain.php` comparing rankings with Solr's score
  explanation.
- Added: request-shield rules for the explain view, tests runnable with `php tests/run.php`.
