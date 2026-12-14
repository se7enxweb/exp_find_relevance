<?php
/**
 * exp_find_relevance tests that need no kernel, no database and no Solr: profile parameters, the recency
 * function, class and exact-match boosts, the cutoff filter and how a profile merges into a request.
 * Run: php tests/run.php (exit 1 on a failure).
 *
 * @license GNU General Public License v2.0 (or any later version)
 */
error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

// Minimal stand-ins for the kernel classes the code under test reads
class eZINI
{
    public static $data = array();
    public static function instance( $file = 'site.ini' ) { return new self(); }
    public function hasVariable( $g, $n ) { return isset( self::$data[$g][$n] ); }
    public function variable( $g, $n ) { return self::$data[$g][$n]; }
    public function hasGroup( $g ) { return isset( self::$data[$g] ); }
    public function group( $g ) { return self::$data[$g]; }
}
class eZExtension { public static function activeExtensions() { return array(); } }

$root = dirname( __DIR__ );
require $root . '/classes/expfindrelevanceprofile.php';
require $root . '/classes/expfindrelevanceclient.php';
require $root . '/classes/expfindrelevanceapplier.php';

// A client that answers the relative cutoff's probe without Solr
class expFindRelevanceTestClient extends expFindRelevanceClient
{
    public $requests = array();
    public $maxScore = 8.0;
    public function __construct() { $this->uri = 'http://test/solr/core'; }
    public function select( array $params )
    {
        $this->requests[] = $params;
        return array( 'response' => array( 'numFound' => 3, 'maxScore' => $this->maxScore, 'docs' => array() ) );
    }
}

$fail = 0;
$n = 0;
function check( $name, $ok )
{
    global $fail, $n;
    $n++;
    if ( !$ok )
    {
        $fail++;
        echo "FAIL: $name\n";
    }
}

eZINI::$data = array(
    'RelevanceSettings' => array( 'ProfileList' => array( 'news', 'exact', 'cut' ) ),
    'Profile_news' => array( 'HalfLifeDays' => '30', 'DecayFloor' => '0.2', 'ClassBoost' => array( 'article' => '1.5', 'folder' => '1', 'bad id' => '3' ),
                             'PhraseFields' => array( 'meta_name_t^6', 'broken field^x' ) ),
    'Profile_exact' => array( 'ExactField' => 'meta_sort_name_ms', 'ExactBoost' => '50', 'BigramFields' => array( 'meta_name_t^4' ), 'PhraseSlop' => '0' ),
    'Profile_cut' => array( 'CutoffMode' => 'relative', 'CutoffValue' => '0.25', 'DecayMode' => 'add', 'HalfLifeDays' => '10', 'DecayWeight' => '2' ),
    'Profile_hidden' => array( 'HalfLifeDays' => '1' ),
);

// Loading
check( 'listed profiles', expFindRelevanceProfile::names() === array( 'news', 'exact', 'cut' ) );
check( 'unlisted profile is refused', expFindRelevanceProfile::fetch( 'hidden' ) === null );
check( 'unsafe profile name is refused', expFindRelevanceProfile::fetch( '../news' ) === null );
$news = expFindRelevanceProfile::fetch( 'news' );
check( 'news loads', $news instanceof expFindRelevanceProfile );

// Numbers without exponent or locale
check( 'number small', expFindRelevanceProfile::number( 1 / ( 30 * 86400000 ) ) === '0.0000000003858025' );
check( 'number plain', expFindRelevanceProfile::number( 1.5 ) === '1.5' );
check( 'number zero', expFindRelevanceProfile::number( 0 ) === '0' );

// Recency: m = 1 / half-life in ms, floor wraps it
$decay = $news->decayFunction();
check( 'decay uses recip and ms', strpos( $decay, 'recip(ms(NOW/HOUR,meta_published_dt),0.0000000003858025,1,1)' ) !== false );
check( 'decay floor', strpos( $decay, 'sum(0.2,product(0.8,' ) === 0 );
// the function's value at one half-life is 0.5 (before the floor)
$m = 1 / ( 30 * 86400000 );
check( 'half-life halves', abs( 1 / ( $m * 30 * 86400000 + 1 ) - 0.5 ) < 1e-12 );

// Class boost: factor 1 and bad identifiers are left out
check( 'class boost', $news->classBoostFunction() === "if(termfreq(meta_class_identifier_ms,'article'),1.5,1)" );

$params = $news->parameters( 'compost tea' );
check( 'multiply mode goes to boost', count( $params['boost'] ) === 2 && $params['bf'] === array() );
check( 'malformed pf entry dropped', $params['pf'] === 'meta_name_t^6' );

// Exact match: lowercased, quoted, escaped
$exact = expFindRelevanceProfile::fetch( 'exact' );
check( 'exact bq', $exact->exactBoostQuery( '  Compost   "Tea" ' ) === 'meta_sort_name_ms:"compost \"tea\""^50' );
check( 'exact bq empty text', $exact->exactBoostQuery( '' ) === '' );
$p = $exact->parameters( 'x' );
check( 'pf2 and ps', $p['pf2'] === 'meta_name_t^4' && $p['ps'] === '0' );
check( 'no decay without half-life', $exact->decayFunction() === '' );

// Field names cannot carry syntax
check( 'clean field', expFindRelevanceProfile::cleanField( 'a_b1' ) === 'a_b1' && expFindRelevanceProfile::cleanField( 'a:b' ) === '' );

// Merging into an ezfind-like request keeps what is there
$applier = new expFindRelevanceApplier( new expFindRelevanceTestClient() );
$request = array( 'q' => 'compost tea', 'qt' => 'ezpublish', 'bq' => 'meta_class_identifier_ms:folder^2', 'fq' => 'meta_installation_id_ms:x', 'boost' => 'existing()' );
$out = $applier->apply( $request, $exact );
check( 'bq string extended', $out['bq'] === 'meta_class_identifier_ms:folder^2 meta_sort_name_ms:"compost tea"^50' );
check( 'qt kept, no defType forced', $out['qt'] === 'ezpublish' && !isset( $out['defType'] ) );
$out = $applier->apply( $request, $news );
check( 'boost list extended', $out['boost'][0] === 'existing()' && count( $out['boost'] ) === 3 );

// Relative cutoff: probe first, then a post filter at share x best
$client = new expFindRelevanceTestClient();
$applier = new expFindRelevanceApplier( $client );
$out = $applier->apply( array( 'q' => 'rainwater harvesting', 'defType' => 'edismax', 'hl' => 'true', 'facet.field' => 'x' ), expFindRelevanceProfile::fetch( 'cut' ) );
$probe = $client->requests[0];
check( 'probe asks one row with score', $probe['rows'] === 1 && $probe['fl'] === 'score' && !isset( $probe['hl'] ) && !isset( $probe['facet.field'] ) );
check( 'probe carries the boosts', isset( $probe['bf'] ) && strpos( $probe['bf'][0], '^2' ) !== false );
check( 'cutoff filter added', end( $out['fq'] ) === '{!frange l=2 cache=false cost=200}query({!edismax v=$q})' );
$report = $applier->report();
check( 'report', $report['cutoff']['best'] === 8.0 && $report['cutoff']['minimum'] === 2.0 );

// No match: no filter
$client->maxScore = 0.0;
$out = $applier->apply( array( 'q' => 'nothing' ), expFindRelevanceProfile::fetch( 'cut' ) );
check( 'no filter without a best score', !isset( $out['fq'] ) );
check( 'defType edismax when no handler chosen', $out['defType'] === 'edismax' );

// Query string with repeated keys
check( 'query string', expFindRelevanceClient::buildQueryString( array( 'fq' => array( 'a:1', 'b:2' ), 'q' => 'x y' ) ) === 'fq=a%3A1&fq=b%3A2&q=x%20y' );

echo ( $fail ? "FAIL" : "PASS" ) . ": $n checks, $fail failed\n";
exit( $fail ? 1 : 0 );
