<?php
namespace SMA;

class Tarikh
{
    private $tarikh;
    private $_sdateWeekName;
    private $_sdateMonthName;
    private $_sMonthDays;
    private $timestamp;
    private $format;
    private $miladiyeardate;
    private $miladimonthdate;
    private $miladidaydate;
    private $miladiweekdate;
    private $shYear;
    private $shMonth;
    private $shDay;
    private $shamsiyeardate;
    private $shamsimonthdate;
    private $shamsidaydate;
    private $pdateWeekName=array(
            "شنبه",
            "یکشنبه",
            "دوشنبه",
            "سه شنبه",
            "چهارشنبه",
            "پنج شنبه",
            "جمعه");
    private $pdateMonthName=array(
            "",
            "فروردین",
            "اردیبهشت",
            "خرداد",
            "تیر",
            "مرداد",
            "شهریور",
            "مهر",
            "آبان",
            "آذر",
            "دی",
            "بهمن",
            "اسفند");
    private $MonthDays=array(0,31,31,31,31,31,31,30,30,30,30,30,29);

    public function tarikhshamsi($format = "", $timestamp = "")
    {
        if (!isset($timestamp)|| is_null($timestamp)||empty($timestamp)) {
            $this->timestamp=time();
        } elseif (is_object($timestamp)) {
                      $this->timestamp = $timestamp->format('U');
        } elseif (is_array($timestamp)) {
                      //$time = $timestamp['year'].'/'.$timestamp['month'].'/'.$timestamp['day'];
                      $this->timestamp = strtotime($timestamp["date"]);
        } else {
                      $this->timestamp = strtotime($timestamp);
        }
        if (!isset($format) || is_null($format) || empty($format)) {
            $format="Y/m/d";
        } else {
            $this->format = $format;
        }
            $this->miladiyeardate=date("Y", $this->timestamp);
            $this->miladimonthdate=date("m", $this->timestamp);
            $this->miladidaydate=date("d", $this->timestamp);
            $this->miladiweekdate=date("w", $this->timestamp);
            list( $this->shYear, $this->shMonth, $this->shDay ) = $this->mtos($this->miladiyeardate, $this->miladimonthdate, $this->miladidaydate);
            
            $date=date("Y-m-d-w", $this->timestamp);
            list( $gYear, $gMonth, $gDay ,$gWeek) = explode('-', $date);
            list( $pYear, $pMonth, $pDay ) = $this->mtos($gYear, $gMonth, $gDay);
            $pWeek=$gWeek+1;
        if ($pWeek==7) {
            $pWeek=0;
        }
            
            $lenghFormat=strlen($format);
            $i=0;
            $result="";
        while ($i<$lenghFormat) {
            $par=$format[$i];
            if ($par=='\\') {
                $result.=$format[++$i];
                $i++;
                continue;
            }
            switch ($par) {
                //Day
                case 'd':
                    $result.=($pDay<10)?"0".$pDay:$pDay;
                    break;
                    
                case 'D':
                    $result.=$this->pdateWeekName[$pWeek];
                    break;
                    
                case 'j':
                    $result.=$pDay;
                    break;
                    
                case 'l':
                    $result.=$this->pdateWeekName[$pWeek];
                    break;
                    
                case 'N':
                    $result.=$pWeek+1;
                    break;
                    
                case 'w':
                    $result.=$pWeek;
                    break;
                    
                case 'z':
                    $result.=$this->DayOfYear($pYear, $pMonth, $pDay);
                    break;
                    
                //Week
                case 'W':
                    $result.=ceil($this->DayOfYear($pYear, $pMonth, $pDay)/7);
                    break;
                    
                //Month
                case 'F':
                    $result.=$this->pdateMonthName[$pMonth];
                    break;
                    
                case 'm':
                    $result.=($pMonth<10)?"0".$pMonth:$pMonth;
                    break;
                    
                case 'mm':
                    $result.=substr($this->pdateMonthName[$pMonth], 0, 6);
                case 'M':
                    $result.=$this->pdateMonthName[$pMonth];
                    break;
                    
                case 'n':
                    $result.=$pMonth;
                    break;
                    
                case 't':
                    $result.=($this->isKabise($pYear) and $pMonth==12)?30:$this->MonthDays[$pMonth];
                    break;
                    
                //Years
                case 'L':
                    $result.=(int)$this->isKabise($pYear);
                    break;
                    
                case 'Y':
                case 'o':
                    $result.=$pYear;
                    break;
                    
                case 'y':
                    $result.=substr($pYear, 2);
                    break;
                    
                //Time
                case 'a':
                case 'A':
                    if (date('a', $this->timestamp+12600)=='am') {
                        $result.=($par=='a')?'ق.ظ':'قبل از ظهر';
                    } else {
                        $result.=($par=='a')?'ب.ظ':'بعد از ظهر';
                    }
                    break;
                    
                case 'B':
                        $result.= date("h:i:s ", $this->timestamp);
                    break;
                case 'g':
                case 'G':
                case 'h':
                        $result.= date("h", $this->timestamp);
                    break;
                case 'H':
                        $result.= date("H", $this->timestamp);
                    break;
                case 'S':
                case 'u':
                case 'i':
                        $result.= date("i", $this->timestamp);
                    break;
                case 's':
                        $result.= date("s", $this->timestamp);
                    break;

                //Timezone
                case 'e':
                case 'I':
                    break;
                case 'O':
                    $result.=$pDay." ".$this->pdateMonthName[$pMonth]." ".$pYear;
                    break;
                case 'MM':
                    $result.=$this->pdateMonthName[$pMonth];
                    break;
                case 'P':
                        $result.=$this->pdateWeekName[$pWeek]."، ".$pDay." ".$this->pdateMonthName[$pMonth]." ".$pYear;
                    break;
                case 'T':
                case 'Z':
                        $result.=date($par, $this->timestamp);
                    break;
                    
                //Full Date/Time
                    
                case 'c':
                        $result.=$pYear."-".$pMonth."-".$pDay."T".date("H::i:sP", $this->timestamp);
                    break;
                    
                case 'r':
                        $result.=$this->pdateWeekName[$pWeek]."، ".$pDay." ".$this->pdateMonthName[$pMonth]." ".$pYear." ".date("H:i:s ", $this->timestamp);
                    break;
                case 'ro':
                        $result.=$this->pdateWeekName[$pWeek]."، ".$pDay." ".substr($this->pdateMonthName[$pMonth], 0, 6)." ".$pYear." ساعت ".date("h:i:s ", $this->timestamp);
                    break;
                case 'U':
                        $result.=$this->timestamp;
                    break;
                default:
                    $result.=$par;
            }
            $i++;
        }
            return $result;
    }
    public function tarikhmiladi($tarikh = "")
    {
        if (!isset($tarikh)|| is_null($tarikh)||empty($tarikh)) {
                $tarikh=date("Y/m/d");// bayad baraye IE tashih shavad
                return $tarikh;
        } else {
            $this->tarikh = $tarikh;
        }
        if (is_object($tarikh)) {
            $tarikh = $tarikh->format('Y/m/d');
            $date_seprator = '/';
        } elseif (is_array($tarikh)) {
            $tarikh = $tarikh['year'].'/'.$tarikh['month'].'/'.$tarikh['day'];
            $date_seprator = '/';
        } elseif (mb_stristr($tarikh, '/') === false) {
            $date_seprator = '-';
        } else {
            $date_seprator = '/';
        }
            $segments = explode($date_seprator, $tarikh);
            $this->shamsiyeardate = $segments[0];
            $this->shamsimonthdate = $segments[1];
            $this->shamsidaydate = $segments[2];
            
        list( $this->mYear, $this->mMonth, $this->mDay ) = $this->stom($this->shamsiyeardate, $this->shamsimonthdate, $this->shamsidaydate);
        return strtotime($this->mYear."/".$this->mMonth."/".$this->mDay);
    }
    private function mtos($g_y, $g_m, $g_d)
    {
        $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
        $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);

        $gy = $g_y-1600;
        $gm = $g_m-1;
        $gd = $g_d-1;

        $g_day_no = 365*$gy+$this->div($gy+3, 4)-$this->div($gy+99, 100)+$this->div($gy+399, 400);

        for ($i=0; $i < $gm; ++$i) {
            $g_day_no += $g_days_in_month[$i];
        }
        if ($gm>1 && (($gy%4==0 && $gy%100!=0) || ($gy%400==0))) {
           /* leap and after Feb */
            $g_day_no++;
        }
        $g_day_no += $gd;

        $j_day_no = $g_day_no-79;

        $j_np = $this->div($j_day_no, 12053); /* 12053 = 365*33 + 32/4 */
        $j_day_no = $j_day_no % 12053;

        $jy = 979+33*$j_np+4*$this->div($j_day_no, 1461); /* 1461 = 365*4 + 4/4 */

        $j_day_no %= 1461;

        if ($j_day_no >= 366) {
            $jy += $this->div($j_day_no-1, 365);
            $j_day_no = ($j_day_no-1)%365;
        }

        for ($i = 0; $i < 11 && $j_day_no >= $j_days_in_month[$i]; ++$i) {
            $j_day_no -= $j_days_in_month[$i];
        }
        $jm = $i+1;
        $jd = $j_day_no+1;

        return array($jy, $jm, $jd);
    }
    private function stom($j_y, $j_m, $j_d)
    {
        $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
        $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
    
   

        $jy = $j_y-979;
        $jm = $j_m-1;
        $jd = $j_d-1;

        $j_day_no = 365*$jy + $this->div($jy, 33)*8 + $this->div($jy%33+3, 4);
        for ($i=0; $i < $jm; ++$i) {
            $j_day_no += $j_days_in_month[$i];
        }

        $j_day_no += $jd;

        $g_day_no = $j_day_no+79;

        $gy = 1600 + 400*$this->div($g_day_no, 146097); /* 146097 = 365*400 + 400/4 - 400/100 + 400/400 */
        $g_day_no = $g_day_no % 146097;

        $leap = true;
        if ($g_day_no >= 36525) { /* 36525 = 365*100 + 100/4 */
            $g_day_no--;
            $gy += 100*$this->div($g_day_no, 36524); /* 36524 = 365*100 + 100/4 - 100/100 */
            $g_day_no = $g_day_no % 36524;

            if ($g_day_no >= 365) {
                  $g_day_no++;
            } else {
                $leap = false;
            }
        }

        $gy += 4*$this->div($g_day_no, 1461); /* 1461 = 365*4 + 4/4 */
        $g_day_no %= 1461;

        if ($g_day_no >= 366) {
            $leap = false;

            $g_day_no--;
            $gy += $this->div($g_day_no, 365);
            $g_day_no = $g_day_no % 365;
        }

        for ($i = 0; $g_day_no >= $g_days_in_month[$i] + ($i == 1 && $leap); $i++) {
            $g_day_no -= $g_days_in_month[$i] + ($i == 1 && $leap);
        }
        $gm = $i+1;
        $gd = $g_day_no+1;

        return array($gy, $gm, $gd);
    }
    function div($a, $b)
    {
        return (int) ($a / $b);
    }
    function DayOfYear($pYear, $pMonth, $pDay)
    {
            global $MonthDays;
            $days=0;
        for ($i=1; $i<$pMonth; $i++) {
            $days+=$MonthDays[$i];
        }
            return $days+$pDay;
    }

    function isKabise($year)
    {
        $mod=$year%33;
        if ($mod==1 or $mod==5 or $mod==9 or $mod==13 or $mod==17 or $mod==22 or $mod==26 or $mod==30) {
            return true;
        }
        return false;
    }

    function pmktime($hour = 0, $minute = 0, $second = 0, $month = 0, $day = 0, $year = 0, $is_dst = -1)
    {
    
        if ($hour==0 && $minute==0 && $second==0 && $month==0 && $day==0 && $year==0) {
            return time();
        }
    
        list($year,$month,$day)=jalali_to_gregorian($year, $month, $day);
    
        return mktime($hour, $minute, $second, $month, $day, $year, $is_dst);
    }

    function pcheckdate($month, $day, $year)
    {
        global $MonthDays;
        if ($month<1 || $month>12 || $year<1  || $year>32767 || $day<1) {
            return false;
        }
        if ($day>$MonthDays[$month]) {
            if ($month!=12 && $day!=12 && !isKabise($year)) {
                return false;
            }
        }
        return true;
    }


    function pgetdate($timestamp = "")
    {
        if ($timestamp==="") {
            $timestamp=mktime();
        }
        list($seconds,$minutes,$hours,$mday,$wday,$mon,$year,$yday,$weekday,$month)=explode("-", pdate("s-i-G-j-w-n-Y-z-l-F", $timestamp));
        return array(
        0=>$timestamp,
        "seconds"=>$seconds,
        "minutes"=>$minutes,
        "hours"=>$hours,
        "mday"=>$mday,
        "wday"=>$wday,
        "mon"=>$mon,
        "year"=>$year,
        "yday"=>$yday,
        "weekday"=>$weekday,
        "month"=>$month,
        );
    }
}
