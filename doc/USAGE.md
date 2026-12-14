# Using exp_find_relevance

## Profiles

A profile is a `[Profile_<name>]` block in `exp_find_relevance.ini` whose name is listed in
`[RelevanceSettings] ProfileList[]`. Every setting is optional:

| Setting | Meaning | Solr parameter |
|---|---|---|
| `DateField`, `FallbackDateField` | date the age is computed from | inside `boost` / `bf` |
| `HalfLifeDays` | age at which half the boost is left; 0 = no decay | `recip(ms(NOW/HOUR,field),1/(days*86400000),1,1)` |
| `DecayFloor` | lowest share of the score an old page keeps (multiply mode) | `sum(floor,product(1-floor,recip(...)))` |
| `DecayMode`, `DecayWeight` | `multiply` (default) or `add` with a weight | `boost` or `bf` |
| `PhraseFields[]` | whole query as a phrase | `pf` |
| `BigramFields[]` | pairs of neighbouring words | `pf2` |
| `PhraseSlop` | words allowed in between | `ps` |
| `ExactField`, `ExactBoost`, `ExactLowercase` | whole-title match on a keyword field | `bq` |
| `ClassField`, `ClassBoost[<identifier>]` | multiplier per class | `boost` with `if(termfreq(...))` |
| `CutoffMode`, `CutoffValue` | `none`, `absolute` (score) or `relative` (share of the best score) | `fq={!frange l=...}query({!edismax v=$q})` |

### How the half-life works

`recip(x, m, a, b)` is `a / (m * x + b)`. With `a = b = 1` and `m = 1 / half-life` (in milliseconds) a page
published now gets 1, a page one half-life old 0.5, two half-lives 0.33, and so on. `NOW/HOUR` rounds the clock to
the hour so that Solr can cache the function.

### Why a relative minimum score

A Solr score depends on the query: the number of words, how rare they are, how many fields matched, the boosts.
A threshold of 0.5 can drop everything for one query and nothing for another. The relative mode asks Solr for the
best score of the very same request first (`rows=1&fl=score`) and filters at `CutoffValue` times that score, with a
post filter (`cost=200`, not cached) so Solr only computes it for documents that matched.

## Templates

```smarty
{* ezfind's fetch with the filter *}
{def $search = fetch( 'ezfind', 'search', hash( 'query', $text, 'limit', 10,
    'extended_attribute_filter', array( hash( 'id', 'exp_relevance', 'params', hash( 'profile', 'news' ) ) ) ) )}

{* the shortcut, same result shape (SearchResult, SearchCount, SearchExtras) *}
{def $search = fetch( 'exp_find_relevance', 'search', hash( 'profile', 'news', 'query', $text,
    'limit', 10, 'subtree_array', array( 2 ), 'class_id', array( 'article' ) ) )}

{* the configured profiles, for a select box *}
{foreach fetch( 'exp_find_relevance', 'profiles' ) as $profile}{$profile.title|wash}{/foreach}
```

## content/search

Set `site.ini [SearchSettings] SearchEngine=expFindRelevanceSolr` and `exp_find_relevance.ini [SearchModule]
Profile=<name>`. A search that already carries an `exp_relevance` filter keeps it.

## Explain view and CLI

`/exp_find_relevance/explain` (policy `exp_find_relevance/explain`) and `bin/php/explain.php` run one search twice
and show rank, name, class, date, score and the move of every hit, plus Solr's explanation. Their base request
comes from `[ExplainSettings]`; keep `QueryFields` and `MinimumMatch` close to your ezfind handler.
