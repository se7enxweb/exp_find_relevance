<?php
/**
 * Compares a search without and with a relevance profile on the command line.
 *
 *   php extension/exp_find_relevance/bin/php/explain.php --profile=news --rows=5 "solr tuning"
 *   php extension/exp_find_relevance/bin/php/explain.php --profile=news --explain --format=json "solr tuning"
 *   php extension/exp_find_relevance/bin/php/explain.php --list
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_find_relevance
 */

require 'autoload.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array(
    'description' => "Compares a search without and with a relevance profile (exp_find_relevance).\n" .
                     "Usage: explain.php --profile=<name> [--rows=10] [--explain] [--format=table|json] [--uri=<core>] \"<text>\"",
    'use-session' => false,
    'use-modules' => true,
    'use-extensions' => true,
) );
$script->startup();
$options = $script->getOptions( '[profile:][rows:][explain][format:][uri:][list]', '[text]', array(
    'profile' => 'Profile name from exp_find_relevance.ini [RelevanceSettings] ProfileList',
    'rows' => 'Hits per side (1-50, default 10)',
    'explain' => 'Print the score explanation of every profiled hit',
    'format' => 'table (default) or json',
    'uri' => 'Solr core URI (default: [SolrSettings] SearchServerURI)',
    'list' => 'List the profiles and the parameters each adds',
) );
$script->initialize();

if ( $options['list'] )
{
    foreach ( expFindRelevanceProfile::names() as $name )
    {
        $profile = expFindRelevanceProfile::fetch( $name );
        $cli->output( $cli->stylize( 'emphasize', $name ) . ' - ' . $profile->title() . ': ' . $profile->description() );
        foreach ( $profile->parameters( '<text>' ) as $key => $value )
        {
            foreach ( (array)$value as $item )
            {
                $cli->output( '    ' . str_pad( $key, 6 ) . ' ' . $item );
            }
        }
        if ( $profile->cutoffMode() !== 'none' )
        {
            $cli->output( '    cutoff ' . $profile->cutoffMode() . ' ' . $profile->cutoffValue() );
        }
    }
    $script->shutdown( 0 );
}

$text = isset( $options['arguments'][0] ) ? (string)$options['arguments'][0] : '';
$profile = expFindRelevanceProfile::fetch( (string)$options['profile'] );
if ( $text === '' || !$profile )
{
    $cli->error( $text === '' ? 'Give a search text.' : "Unknown profile '" . $options['profile'] . "'. Profiles: " . implode( ', ', expFindRelevanceProfile::names() ) );
    $script->shutdown( 1 );
}

$client = new expFindRelevanceClient( $options['uri'] ? $options['uri'] : false );
$explainer = new expFindRelevanceExplainer( $client );
$result = $explainer->compare( $text, $profile, $options['rows'] ? (int)$options['rows'] : 10 );

if ( $options['format'] === 'json' )
{
    $cli->output( json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
    $script->shutdown( $result['ok'] ? 0 : 1 );
}
if ( !$result['ok'] )
{
    $cli->error( 'FAIL: ' . $result['error'] );
    $script->shutdown( 1 );
}

$line = function ( array $row, $profiled )
{
    $move = '';
    if ( $profiled )
    {
        $move = $row['move'] === null ? 'new' : ( $row['move'] > 0 ? '+' . $row['move'] : ( $row['move'] < 0 ? (string)$row['move'] : '=' ) );
    }
    return sprintf( '%3d  %-48s %-12s %-10s %12.6f  %s', $row['rank'], mb_substr( $row['name'], 0, 48 ), mb_substr( $row['class'], 0, 12 ), $row['day'], $row['score'], $move );
};

$cli->output( 'Core: ' . $result['uri'] . '   text: "' . $text . '"   profile: ' . $profile->name() );
$cli->output( '' );
$cli->output( $cli->stylize( 'emphasize', 'Without a profile (' . $result['base_total'] . ' hits)' ) );
foreach ( $result['base'] as $row )
{
    $cli->output( $line( $row, false ) );
}
$cli->output( '' );
$cli->output( $cli->stylize( 'emphasize', 'With ' . $profile->name() . ' (' . $result['profiled_total'] . ' hits)' ) );
foreach ( $result['profiled'] as $row )
{
    $cli->output( $line( $row, true ) );
}
$report = $result['report'];
if ( !empty( $report['cutoff'] ) )
{
    $c = $report['cutoff'];
    $cli->output( '' );
    $cli->output( 'Minimum score: ' . $c['mode'] . ( $c['minimum'] !== null ? ' ' . round( $c['minimum'], 6 ) : ' (not applied)' ) .
                  ( $c['mode'] === 'relative' ? ' = ' . $c['share'] . ' x best ' . round( (float)$c['best'], 6 ) : '' ) );
}
if ( $options['explain'] )
{
    foreach ( $result['profiled'] as $row )
    {
        $cli->output( '' );
        $cli->output( $cli->stylize( 'emphasize', '#' . $row['rank'] . ' ' . $row['name'] ) );
        $cli->output( $row['explain'] );
    }
}
$script->shutdown( 0 );
