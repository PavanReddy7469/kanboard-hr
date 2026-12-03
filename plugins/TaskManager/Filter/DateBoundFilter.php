<?php

namespace Kanboard\Plugin\TaskManager\Filter;

use Kanboard\Core\DateParser;
use Kanboard\Core\Filter\FilterInterface;
use Kanboard\Filter\BaseFilter;

/**
 * One end of a date range, as its own search token.
 *
 * The filter panel's Start date and Due Date rows have two inputs each, so the
 * search string has to carry two bounds. Neither way of doing that with the
 * tokens Kanboard ships actually works:
 *
 *   due:>=2026-11-01 due:<=2026-11-30
 *       One token twice. LexerBuilder::applyFilters() sees a repeated token
 *       and wraps it in an OrCriteria, so this asks for tasks due on or after
 *       the 1st OR on or before the 30th - which is very nearly every task
 *       that has a due date at all. The range widened the result set instead
 *       of narrowing it.
 *
 *   dueRange:2026-11-01..2026-11-30
 *       The convention core uses for createdRange. It cannot survive the
 *       lexer: the value pattern for a date is
 *       /^([<=>]{0,2}[0-9]{4}-[0-9]{2}-[0-9]{2})/, which stops after ten
 *       characters, so the filter is handed "2026-11-01", explode('..') on it
 *       returns one element, and BaseDateRangeFilter::applyDateFilter()
 *       returns without touching the query. The "..2026-11-30" left over
 *       becomes a title search. Core's own createdRange: has this bug when it
 *       is typed into the search box.
 *
 * So each bound gets a token of its own - dueFrom, dueTo, startedFrom,
 * startedTo - carrying a plain yyyy-mm-dd date. Distinct tokens are ANDed by
 * the QueryBuilder, which is what a range means, and a plain date is exactly
 * what the lexer's date pattern matches whole.
 *
 * One class serves all four; GridModel registers four configured instances.
 *
 * @package Kanboard\Plugin\TaskManager\Filter
 */
class DateBoundFilter extends BaseFilter implements FilterInterface
{
    /**
     * @var string Search token, e.g. 'dueFrom'
     */
    protected $attribute = '';

    /**
     * @var string Fully qualified column, e.g. 'tasks.date_due'
     */
    protected $field = '';

    /**
     * @var bool true for the lower bound (>=), false for the upper (<=)
     */
    protected $lower = true;

    /**
     * @var DateParser
     */
    protected $dateParser;

    /**
     * Configure which bound of which column this instance is.
     *
     * @param  string $attribute
     * @param  string $field
     * @param  bool   $lower
     * @return $this
     */
    public function configure($attribute, $field, $lower)
    {
        $this->attribute = $attribute;
        $this->field = $field;
        $this->lower = (bool) $lower;
        return $this;
    }

    /**
     * @param  DateParser $dateParser
     * @return $this
     */
    public function setDateParser(DateParser $dateParser)
    {
        $this->dateParser = $dateParser;
        return $this;
    }

    /**
     * @return string[]
     */
    public function getAttributes()
    {
        return array($this->attribute);
    }

    /**
     * Resolve a bound to a timestamp, or 0 if it is not a date we understand.
     *
     * Static so it can be tested without a container. Returning 0 rather than
     * throwing matters: the value comes from a URL, so a hand-typed
     * dueFrom:yesterday must leave the query alone instead of either exploding
     * or quietly filtering on 1970.
     *
     * Both bounds are rebuilt from the calendar date with mktime() rather than
     * taken as given, for two separate reasons.
     *
     * The lower bound is floored to local midnight because apply() hands the
     * DateParser "2026-11-01 00:00", and DateTime::createFromFormat() fills any
     * field the format does not mention from the current clock. PHP 8.3 zeroes
     * the seconds once H:i is given, so the parse happens to land exactly on
     * midnight - but relying on that would allow a lower bound of
     * midnight-plus-thirty-seconds on another build, and task due dates are
     * routinely stored at exactly midnight. The range would then drop the very
     * tasks due on its first day, invisibly.
     *
     * The upper bound is the second before the NEXT day's midnight, not
     * midnight plus 86399. On the day a timezone springs forward the local day
     * is 23 hours long, so adding 86399 overshoots into 00:59:59 of the day
     * after - a range ending "on the 29th" would quietly include tasks due on
     * the 30th. mktime() normalises day + 1 across month and year ends by
     * itself, which is the whole reason the arithmetic is written this way.
     *
     * @param  int  $timestamp  what the DateParser made of the value
     * @param  bool $lower
     * @return int
     */
    public static function boundary($timestamp, $lower)
    {
        $timestamp = (int) $timestamp;

        if ($timestamp <= 0) {
            return 0;
        }

        $month = (int) date('m', $timestamp);
        $day   = (int) date('d', $timestamp);
        $year  = (int) date('Y', $timestamp);

        if ($lower) {
            return mktime(0, 0, 0, $month, $day, $year);
        }

        return mktime(0, 0, 0, $month, $day + 1, $year) - 1;
    }

    /**
     * @return FilterInterface
     */
    public function apply()
    {
        $timestamp = 0;

        if ($this->dateParser !== null) {
            $timestamp = $this->dateParser->getTimestamp($this->value.' 00:00');
        }

        $boundary = self::boundary($timestamp, $this->lower);

        if ($boundary === 0) {
            return $this;
        }

        if ($this->lower) {
            $this->query->gte($this->field, $boundary);
        } else {
            $this->query->lte($this->field, $boundary);
        }

        return $this;
    }
}
