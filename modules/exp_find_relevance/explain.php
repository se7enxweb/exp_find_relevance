<?php
/**
 * exp_find_relevance/explain: one search, without and with a relevance profile, side by side, with the
 * score explanation of every hit.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_find_relevance
 */

/** @var eZModule $Module */
$Module = $Params['Module'];
$ini = eZINI::instance( 'exp_find_relevance.ini' );
$defaultRows = $ini->hasVariable( 'ExplainSettings', 'Rows' ) ? (int)$ini->variable( 'ExplainSettings', 'Rows' ) : 10;

// The form posts here (ezformtoken checks it); the answer is the same view with view parameters
if ( $Module->isCurrentAction( 'Explain' ) )
{
    $profile = $Module->hasActionParameter( 'Profile' ) ? (string)$Module->actionParameter( 'Profile' ) : '';
    $text = $Module->hasActionParameter( 'Text' ) ? trim( (string)$Module->actionParameter( 'Text' ) ) : '';
    $rows = $Module->hasActionParameter( 'Rows' ) ? (int)$Module->actionParameter( 'Rows' ) : $defaultRows;
    $target = '/exp_find_relevance/explain';
    if ( $profile !== '' && preg_match( '/^[A-Za-z0-9_]+$/', $profile ) )
    {
        $target .= '/(profile)/' . $profile;
    }
    if ( $text !== '' )
    {
        // a slash would end the view parameter; the explain view never needs one
        $target .= '/(text)/' . str_replace( array( '/', '(', ')' ), ' ', mb_substr( $text, 0, 200 ) );
    }
    $target .= '/(rows)/' . max( 1, min( 50, $rows ) );
    return $Module->redirectTo( $target );
}

$profileName = isset( $Params['Profile'] ) ? (string)$Params['Profile'] : '';
$text = isset( $Params['Text'] ) ? trim( rawurldecode( (string)$Params['Text'] ) ) : '';
$rows = isset( $Params['Rows'] ) && (int)$Params['Rows'] > 0 ? min( 50, (int)$Params['Rows'] ) : max( 1, min( 50, $defaultRows ) );

$names = expFindRelevanceProfile::names();
if ( $profileName === '' && $names )
{
    $profileName = $names[0];
}
$profile = expFindRelevanceProfile::fetch( $profileName );

$comparison = null;
$profileParameters = array();
if ( $profile )
{
    $profileParameters = $profile->parameters( $text );
}
if ( $text !== '' )
{
    $explainer = new expFindRelevanceExplainer();
    $comparison = $explainer->compare( $text, $profile, $rows );
}

$profiles = array();
foreach ( $names as $name )
{
    $item = expFindRelevanceProfile::fetch( $name );
    $profiles[] = array( 'name' => $name, 'title' => $item->title(), 'description' => $item->description() );
}

$tpl = eZTemplate::factory();
$tpl->setVariable( 'profiles', $profiles );
$tpl->setVariable( 'profile_name', $profile ? $profile->name() : '' );
$tpl->setVariable( 'profile_title', $profile ? $profile->title() : '' );
$tpl->setVariable( 'profile_description', $profile ? $profile->description() : '' );
$tpl->setVariable( 'profile_parameters', $profileParameters );
$tpl->setVariable( 'text', $text );
$tpl->setVariable( 'rows', $rows );
$tpl->setVariable( 'comparison', $comparison );
// credentials in the URI never reach the page
$tpl->setVariable( 'server_uri', preg_replace( '#//[^/@]+@#', '//***@', expFindRelevanceClient::configuredURI() ) );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:exp_find_relevance/explain.tpl' );
$Result['path'] = array(
    array( 'url' => false, 'text' => ezpI18n::tr( 'exp_find_relevance', 'Search relevance' ) ),
    array( 'url' => false, 'text' => ezpI18n::tr( 'exp_find_relevance', 'Explain' ) ),
);
