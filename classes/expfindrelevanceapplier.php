<?php
/**
 * Merges a relevance profile into a Solr request: the parameters ezfind builds, or the ones the explain view
 * and the CLI build themselves.
 *
 * Existing values are kept and extended, never replaced, except pf/pf2/ps, which a profile that sets them
 * owns (Solr reads one value of each). The minimum score is added last because the relative mode needs the
 * finished request: it asks Solr for the best score of the very same query first (rows=1, fl=score), then
 * filters at the configured share of it.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_find_relevance
 */

class expFindRelevanceApplier
{
    /** @var expFindRelevanceClient|null */
    protected $client;

    /** @var array what the last apply() did, for the explain view */
    protected $report = array();

    /**
     * @param expFindRelevanceClient|null $client used for the relative cutoff only; null makes a default one
     */
    public function __construct( $client = null )
    {
        $this->client = $client;
    }

    /**
     * @param array $params the Solr request parameters; 'q' holds the search text
     * @param expFindRelevanceProfile $profile
     * @param string|null $text the plain search text for the exact match (default: $params['q'])
     * @return array the request with the profile applied
     */
    public function apply( array $params, expFindRelevanceProfile $profile, $text = null )
    {
        if ( $text === null )
        {
            $text = isset( $params['q'] ) ? (string)$params['q'] : '';
        }
        $this->report = array( 'profile' => $profile->name(), 'added' => array(), 'cutoff' => null );

        $add = $profile->parameters( $text );
        foreach ( array( 'boost', 'bf' ) as $key )
        {
            if ( $add[$key] )
            {
                $params[$key] = array_values( array_filter( array_merge( self::asList( isset( $params[$key] ) ? $params[$key] : array() ), $add[$key] ), 'strlen' ) );
                $this->report['added'][$key] = $add[$key];
            }
        }
        if ( $add['bq'] )
        {
            // ezfind sends bq as one string (its QueryBoost settings); keep it a string, joined with a space
            $existing = isset( $params['bq'] ) ? $params['bq'] : '';
            if ( is_array( $existing ) )
            {
                $params['bq'] = array_merge( $existing, $add['bq'] );
            }
            else
            {
                $params['bq'] = trim( $existing . ' ' . implode( ' ', $add['bq'] ) );
            }
            $this->report['added']['bq'] = $add['bq'];
        }
        foreach ( array( 'pf', 'pf2', 'ps' ) as $key )
        {
            if ( isset( $add[$key] ) )
            {
                $params[$key] = $add[$key];
                $this->report['added'][$key] = $add[$key];
            }
        }
        // pf, pf2 and boost are edismax parameters; a request that left the parser to the handler gets it here
        if ( !isset( $params['defType'] ) && !isset( $params['qt'] ) )
        {
            $params['defType'] = 'edismax';
        }

        return $this->applyCutoff( $params, $profile );
    }

    /**
     * @param array $params
     * @param expFindRelevanceProfile $profile
     * @return array
     */
    protected function applyCutoff( array $params, expFindRelevanceProfile $profile )
    {
        $mode = $profile->cutoffMode();
        $value = $profile->cutoffValue();
        if ( $mode === 'none' || $value <= 0 )
        {
            return $params;
        }

        if ( $mode === 'absolute' )
        {
            $minimum = $value;
            $this->report['cutoff'] = array( 'mode' => 'absolute', 'minimum' => $minimum );
        }
        else
        {
            $best = $this->bestScore( $params );
            if ( $best === null || $best <= 0 )
            {
                // nothing matched, or Solr did not answer: no filter, the search runs as it would have
                $this->report['cutoff'] = array( 'mode' => 'relative', 'share' => $value, 'best' => $best, 'minimum' => null );
                return $params;
            }
            $minimum = $best * $value;
            $this->report['cutoff'] = array( 'mode' => 'relative', 'share' => $value, 'best' => $best, 'minimum' => $minimum );
        }

        $params['fq'] = self::asList( isset( $params['fq'] ) ? $params['fq'] : array() );
        $params['fq'][] = expFindRelevanceProfile::minimumScoreFilter( $minimum );
        return $params;
    }

    /**
     * The best score of the request as it stands: same query, filters and boosts, one row, no extras.
     *
     * @param array $params
     * @return float|null
     */
    public function bestScore( array $params )
    {
        $probe = $params;
        foreach ( array_keys( $probe ) as $key )
        {
            // highlighting, facets, spellcheck and clustering cost time and change nothing in the score
            if ( preg_match( '/^(hl|facet|spellcheck|clustering|carrot|debug|explainOther|stats|group)(\.|$)/', $key ) )
            {
                unset( $probe[$key] );
            }
        }
        $probe['start'] = 0;
        $probe['rows'] = 1;
        $probe['fl'] = 'score';
        $probe['sort'] = 'score desc';
        $client = $this->client ? $this->client : new expFindRelevanceClient();
        $answer = $client->select( $probe );
        if ( !is_array( $answer ) || !isset( $answer['response']['maxScore'] ) )
        {
            return null;
        }
        return (float)$answer['response']['maxScore'];
    }

    /**
     * What the last apply() added, and the cutoff it computed.
     *
     * @return array
     */
    public function report()
    {
        return $this->report;
    }

    /**
     * @param mixed $value
     * @return array
     */
    public static function asList( $value )
    {
        if ( is_array( $value ) )
        {
            return array_values( $value );
        }
        $value = trim( (string)$value );
        return $value === '' ? array() : array( $value );
    }
}
