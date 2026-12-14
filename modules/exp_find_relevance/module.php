<?php
/**
 * exp_find_relevance module: the explain view, which compares a search with and without a relevance profile.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_find_relevance
 */
$Module = array( 'name' => 'exp_find_relevance', 'variable_params' => false );

$ViewList = array();
// The settings travel as view parameters: /exp_find_relevance/explain/(profile)/news/(text)/solr%20tips/(rows)/10
// The form posts once (with the form token) and is redirected to that address, so a result can be bookmarked.
$ViewList['explain'] = array(
    'script' => 'explain.php',
    'functions' => array( 'explain' ),
    'default_navigation_part' => 'ezsetupnavigationpart',
    'ui_context' => 'administration',
    'params' => array(),
    'unordered_params' => array( 'profile' => 'Profile', 'text' => 'Text', 'rows' => 'Rows' ),
    'single_post_actions' => array( 'ExpFindRelevanceExplainButton' => 'Explain' ),
    'post_action_parameters' => array( 'Explain' => array( 'Profile' => 'ExpFindRelevanceProfile', 'Text' => 'ExpFindRelevanceText', 'Rows' => 'ExpFindRelevanceRows' ) ),
);

$FunctionList = array();
$FunctionList['explain'] = array();
