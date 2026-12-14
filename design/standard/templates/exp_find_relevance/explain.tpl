{* exp_find_relevance/explain: one search without and with a relevance profile, with Solr's score explanation *}
<div class="exp-fr">
<div class="exp-fr-head">
    <h1>{'Search relevance: explain'|i18n( 'exp_find_relevance' )}</h1>
    <p class="exp-fr-muted">{'Runs the same search twice, without and with a relevance profile, and shows how every hit was scored.'|i18n( 'exp_find_relevance' )} {'Solr core'|i18n( 'exp_find_relevance' )}: <code>{$server_uri|wash}</code></p>
</div>

<form class="exp-fr-form a4-card" method="post" action={'/exp_find_relevance/explain'|ezurl}>
    <label class="exp-fr-field">
        <span>{'Search text'|i18n( 'exp_find_relevance' )}</span>
        <input type="search" name="ExpFindRelevanceText" value="{$text|wash}" maxlength="200" required="required" />
    </label>
    <label class="exp-fr-field">
        <span>{'Profile'|i18n( 'exp_find_relevance' )}</span>
        <select name="ExpFindRelevanceProfile">
        {foreach $profiles as $item}
            <option value="{$item.name|wash}"{if eq( $item.name, $profile_name )} selected="selected"{/if}>{$item.title|wash}</option>
        {/foreach}
        </select>
    </label>
    <label class="exp-fr-field exp-fr-field-small">
        <span>{'Top'|i18n( 'exp_find_relevance' )}</span>
        <input type="number" name="ExpFindRelevanceRows" value="{$rows|wash}" min="1" max="50" />
    </label>
    <input type="submit" class="button defaultbutton a4-btn" name="ExpFindRelevanceExplainButton" value="{'Explain'|i18n( 'exp_find_relevance' )}" />
</form>

{if $profile_name}
<section class="exp-fr-profile a4-card">
    <h2>{'Profile'|i18n( 'exp_find_relevance' )}: {$profile_title|wash} <code>{$profile_name|wash}</code></h2>
    {if $profile_description}<p>{$profile_description|wash}</p>{/if}
    <dl class="exp-fr-params">
    {foreach $profile_parameters as $key => $value}
        {if or( and( is_array( $value ), count( $value )|gt( 0 ) ), and( is_array( $value )|not, $value|ne( '' ) ) )}
        <dt>{$key|wash}</dt>
        <dd>{if is_array( $value )}{foreach $value as $part}<code>{$part|wash}</code>{delimiter}<br />{/delimiter}{/foreach}{else}<code>{$value|wash}</code>{/if}</dd>
        {/if}
    {/foreach}
    </dl>
</section>
{/if}

{if $comparison}
    {if $comparison.ok|not}
    <div class="message-error exp-fr-error"><p>{$comparison.error|wash}</p></div>
    {else}
    {if $comparison.report.cutoff}
    <p class="exp-fr-cutoff">
        {'Minimum score'|i18n( 'exp_find_relevance' )} ({$comparison.report.cutoff.mode|wash}):
        {if $comparison.report.cutoff.minimum}{$comparison.report.cutoff.minimum|l10n( 'number' )}{else}-{/if}
        {if eq( $comparison.report.cutoff.mode, 'relative' )}
            = {$comparison.report.cutoff.share|wash} &times; {'best score'|i18n( 'exp_find_relevance' )} {$comparison.report.cutoff.best|l10n( 'number' )}
        {/if}
        &middot; {'hits'|i18n( 'exp_find_relevance' )}: {$comparison.base_total} &rarr; {$comparison.profiled_total}
    </p>
    {/if}
    <div class="exp-fr-grid">
    {foreach array( hash( 'title', 'Without a profile'|i18n( 'exp_find_relevance' ), 'rows', $comparison.base, 'total', $comparison.base_total, 'profiled', false() ),
                    hash( 'title', concat( 'With'|i18n( 'exp_find_relevance' ), ' ', $profile_title ), 'rows', $comparison.profiled, 'total', $comparison.profiled_total, 'profiled', true() ) ) as $side}
        <section class="a4-card exp-fr-side">
            <h2>{$side.title|wash} <span class="exp-fr-muted">({$side.total} {'hits'|i18n( 'exp_find_relevance' )})</span></h2>
            <table class="list a4-table exp-fr-table">
                <thead><tr>
                    <th>#</th><th>{'Name'|i18n( 'exp_find_relevance' )}</th><th>{'Class'|i18n( 'exp_find_relevance' )}</th>
                    <th>{'Published'|i18n( 'exp_find_relevance' )}</th><th class="exp-fr-num">{'Score'|i18n( 'exp_find_relevance' )}</th>
                    {if $side.profiled}<th class="exp-fr-num">{'Move'|i18n( 'exp_find_relevance' )}</th>{/if}
                </tr></thead>
                <tbody>
                {foreach $side.rows as $row}
                <tr>
                    <td>{$row.rank}</td>
                    <td>
                        {$row.name|wash}
                        {if $row.explain}
                        <details class="exp-fr-explain"><summary>{'Explain'|i18n( 'exp_find_relevance' )}</summary><pre>{$row.explain|wash}</pre></details>
                        {/if}
                    </td>
                    <td><code>{$row.class|wash}</code></td>
                    <td>{$row.day|wash}</td>
                    <td class="exp-fr-num">{$row.score|l10n( 'number' )}</td>
                    {if $side.profiled}
                    <td class="exp-fr-num">
                        {if is_null( $row.move )}<span class="exp-fr-new">{'new'|i18n( 'exp_find_relevance' )}</span>
                        {elseif $row.move|gt( 0 )}<span class="exp-fr-up">+{$row.move}</span>
                        {elseif $row.move|lt( 0 )}<span class="exp-fr-down">{$row.move}</span>
                        {else}<span class="exp-fr-muted">=</span>{/if}
                    </td>
                    {/if}
                </tr>
                {/foreach}
                </tbody>
            </table>
        </section>
    {/foreach}
    </div>
    {/if}
{/if}
</div>
