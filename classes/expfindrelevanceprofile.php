<?php
/**
 * A named relevance profile from exp_find_relevance.ini, turned into Solr request parameters.
 *
 * A profile is a [Profile_<name>] block. It can combine four things, each optional:
 *  - recency decay: the score is multiplied (or raised) by recip(age, 1/half-life, 1, 1), so a document
 *    exactly one half-life old keeps half of the boost, with an optional floor;
 *  - phrase boosts: pf / pf2 / ps for whole-phrase and word-pair matches, and an exact-match clause on a
 *    keyword (not tokenized) copy of the title;
 *  - class boosts: a multiplier per content class;
 *  - a minimum score: absolute (a fixed score) or relative (a share of the best score of the same query).
 *
 * The class only builds parameters; it never talks to Solr. expFindRelevanceApplier merges them into a
 * request, expFindRelevanceClient sends one.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_find_relevance
 */

class expFindRelevanceProfile
{
    const MS_PER_DAY = 86400000;

    /** @var string */
    protected $name;

    /** @var array the settings of the [Profile_<name>] block, with defaults filled in */
    protected $settings;

    /**
     * @param string $name
     * @param array $settings the raw block, as eZINI::group() returns it
     */
    public function __construct( $name, array $settings )
    {
        $this->name = (string)$name;
        $this->settings = array_merge( self::defaults(), $settings );
    }

    /**
     * Every setting a profile knows, with the value used when the block leaves it out.
     *
     * @return array
     */
    public static function defaults()
    {
        return array(
            'Name' => '',
            'Description' => '',
            'DateField' => 'meta_published_dt',
            'FallbackDateField' => '',
            'HalfLifeDays' => '0',
            'DecayFloor' => '0',
            'DecayMode' => 'multiply',
            'DecayWeight' => '1',
            'PhraseFields' => array(),
            'BigramFields' => array(),
            'PhraseSlop' => '',
            'ExactField' => '',
            'ExactBoost' => '0',
            'ExactLowercase' => 'enabled',
            'ClassField' => 'meta_class_identifier_ms',
            'ClassBoost' => array(),
            'CutoffMode' => 'none',
            'CutoffValue' => '0',
        );
    }

    /**
     * Loads a profile by name, or returns null when exp_find_relevance.ini has no such block or the name is
     * not in [RelevanceSettings] ProfileList.
     *
     * @param string $name
     * @return expFindRelevanceProfile|null
     */
    public static function fetch( $name )
    {
        $name = trim( (string)$name );
        if ( $name === '' || !preg_match( '/^[A-Za-z0-9_]+$/', $name ) )
        {
            return null;
        }
        $ini = eZINI::instance( 'exp_find_relevance.ini' );
        $list = $ini->hasVariable( 'RelevanceSettings', 'ProfileList' ) ? (array)$ini->variable( 'RelevanceSettings', 'ProfileList' ) : array();
        if ( !in_array( $name, $list, true ) || !$ini->hasGroup( 'Profile_' . $name ) )
        {
            return null;
        }
        return new self( $name, $ini->group( 'Profile_' . $name ) );
    }

    /**
     * The names of all profiles in [RelevanceSettings] ProfileList that have a block.
     *
     * @return string[]
     */
    public static function names()
    {
        $ini = eZINI::instance( 'exp_find_relevance.ini' );
        $list = $ini->hasVariable( 'RelevanceSettings', 'ProfileList' ) ? (array)$ini->variable( 'RelevanceSettings', 'ProfileList' ) : array();
        $names = array();
        foreach ( $list as $name )
        {
            if ( $ini->hasGroup( 'Profile_' . $name ) )
            {
                $names[] = $name;
            }
        }
        return $names;
    }

    /** @return string */
    public function name()
    {
        return $this->name;
    }

    /** @return string the human readable name, or the identifier */
    public function title()
    {
        return $this->settings['Name'] !== '' ? $this->settings['Name'] : $this->name;
    }

    /** @return string */
    public function description()
    {
        return (string)$this->settings['Description'];
    }

    /**
     * @param string $key
     * @return mixed
     */
    public function setting( $key )
    {
        return isset( $this->settings[$key] ) ? $this->settings[$key] : null;
    }

    /** @return string none, absolute or relative */
    public function cutoffMode()
    {
        $mode = strtolower( trim( (string)$this->settings['CutoffMode'] ) );
        return in_array( $mode, array( 'absolute', 'relative' ), true ) ? $mode : 'none';
    }

    /** @return float */
    public function cutoffValue()
    {
        $value = (float)$this->settings['CutoffValue'];
        if ( $this->cutoffMode() === 'relative' )
        {
            // a share of the best score; 1 would keep only ties with the top hit
            $value = max( 0.0, min( 1.0, $value ) );
        }
        return max( 0.0, $value );
    }

    /**
     * The recency decay as a Solr function, or '' when the profile has no half-life.
     * recip(x, m, a, b) = a / (m * x + b); with m = 1 / half-life and a = b = 1 the value is 1 for a document
     * published now and 0.5 for one exactly one half-life old. NOW/HOUR keeps the function the same for an
     * hour, so Solr's caches still work.
     *
     * @return string
     */
    public function decayFunction()
    {
        $days = (float)$this->settings['HalfLifeDays'];
        $field = self::cleanField( $this->settings['DateField'] );
        if ( $days <= 0 || $field === '' )
        {
            return '';
        }
        $m = self::number( 1 / ( $days * self::MS_PER_DAY ) );
        $fallback = self::cleanField( $this->settings['FallbackDateField'] );
        $age = 'ms(NOW/HOUR,' . $field . ')';
        if ( $fallback !== '' )
        {
            $age = 'if(exists(' . $field . '),ms(NOW/HOUR,' . $field . '),ms(NOW/HOUR,' . $fallback . '))';
        }
        $decay = 'recip(' . $age . ',' . $m . ',1,1)';

        $floor = max( 0.0, min( 1.0, (float)$this->settings['DecayFloor'] ) );
        if ( $floor > 0 && $this->decayMode() === 'multiply' )
        {
            // never below the floor: floor + (1 - floor) * decay
            $decay = 'sum(' . self::number( $floor ) . ',product(' . self::number( 1 - $floor ) . ',' . $decay . '))';
        }
        return $decay;
    }

    /** @return string multiply or add */
    public function decayMode()
    {
        return strtolower( trim( (string)$this->settings['DecayMode'] ) ) === 'add' ? 'add' : 'multiply';
    }

    /**
     * The multiplier per content class as one Solr function, or '' without class boosts.
     *
     * @return string
     */
    public function classBoostFunction()
    {
        $field = self::cleanField( $this->settings['ClassField'] );
        $parts = array();
        foreach ( (array)$this->settings['ClassBoost'] as $identifier => $factor )
        {
            $identifier = (string)$identifier;
            $factor = (float)$factor;
            if ( $field === '' || !preg_match( '/^[A-Za-z0-9_]+$/', $identifier ) || $factor <= 0 || $factor == 1.0 )
            {
                continue;
            }
            $parts[] = 'if(termfreq(' . $field . ',\'' . $identifier . '\'),' . self::number( $factor ) . ',1)';
        }
        if ( !$parts )
        {
            return '';
        }
        return count( $parts ) === 1 ? $parts[0] : 'product(' . implode( ',', $parts ) . ')';
    }

    /**
     * The boost query for an exact title match, or '' when the profile has none.
     *
     * @param string $text the visitor's search text
     * @return string
     */
    public function exactBoostQuery( $text )
    {
        $field = self::cleanField( $this->settings['ExactField'] );
        $boost = (float)$this->settings['ExactBoost'];
        $text = trim( preg_replace( '/\s+/u', ' ', (string)$text ) );
        if ( $field === '' || $boost <= 0 || $text === '' )
        {
            return '';
        }
        if ( $this->settings['ExactLowercase'] !== 'disabled' )
        {
            $text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
        }
        return $field . ':"' . addcslashes( $text, '"\\' ) . '"^' . self::number( $boost );
    }

    /**
     * The parameters this profile adds, before they are merged into a request (see expFindRelevanceApplier).
     * Keys: boost (list), bf (list), bq (list), pf, pf2, ps. The cutoff is not included: it needs the query.
     *
     * @param string $text the visitor's search text
     * @return array
     */
    public function parameters( $text )
    {
        $params = array( 'boost' => array(), 'bf' => array(), 'bq' => array() );

        $decay = $this->decayFunction();
        if ( $decay !== '' )
        {
            if ( $this->decayMode() === 'add' )
            {
                $params['bf'][] = $decay . '^' . self::number( max( 0.0, (float)$this->settings['DecayWeight'] ) );
            }
            else
            {
                $params['boost'][] = $decay;
            }
        }

        $classBoost = $this->classBoostFunction();
        if ( $classBoost !== '' )
        {
            $params['boost'][] = $classBoost;
        }

        $exact = $this->exactBoostQuery( $text );
        if ( $exact !== '' )
        {
            $params['bq'][] = $exact;
        }

        $pf = self::fieldList( $this->settings['PhraseFields'] );
        if ( $pf !== '' )
        {
            $params['pf'] = $pf;
        }
        $pf2 = self::fieldList( $this->settings['BigramFields'] );
        if ( $pf2 !== '' )
        {
            $params['pf2'] = $pf2;
        }
        if ( trim( (string)$this->settings['PhraseSlop'] ) !== '' )
        {
            $params['ps'] = (string)max( 0, (int)$this->settings['PhraseSlop'] );
        }
        return $params;
    }

    /**
     * The filter that drops every document scoring below $minimum for the query in the request. It is a post
     * filter (cost 200, not cached), so Solr computes it only for documents that matched everything else.
     * The nested edismax query takes q, qf, pf, bf, bq and boost from the request, so the score compared is
     * the final score the visitor's ranking uses.
     *
     * @param float $minimum
     * @return string
     */
    public static function minimumScoreFilter( $minimum )
    {
        return '{!frange l=' . self::number( $minimum ) . ' cache=false cost=200}query({!edismax v=$q})';
    }

    /**
     * Keeps a Solr field name to letters, digits and underscores, so a setting cannot inject syntax.
     *
     * @param mixed $field
     * @return string
     */
    public static function cleanField( $field )
    {
        $field = trim( (string)$field );
        return preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', $field ) ? $field : '';
    }

    /**
     * "field^boost" entries of a settings list joined for pf/pf2/qf; malformed entries are left out.
     *
     * @param mixed $list
     * @return string
     */
    public static function fieldList( $list )
    {
        $out = array();
        foreach ( (array)$list as $entry )
        {
            $entry = trim( (string)$entry );
            if ( preg_match( '/^([A-Za-z_][A-Za-z0-9_]*)(\^[0-9]+(\.[0-9]+)?)?$/', $entry ) )
            {
                $out[] = $entry;
            }
        }
        return implode( ' ', $out );
    }

    /**
     * A float as Solr reads it: no exponent, no locale comma, no trailing zeros.
     *
     * @param float $value
     * @return string
     */
    public static function number( $value )
    {
        $value = (float)$value;
        if ( $value == 0.0 )
        {
            return '0';
        }
        $digits = max( 0, 6 - (int)floor( log10( abs( $value ) ) ) );
        $text = number_format( $value, min( 20, $digits ), '.', '' );
        if ( strpos( $text, '.' ) !== false )
        {
            $text = rtrim( rtrim( $text, '0' ), '.' );
        }
        return $text;
    }
}
