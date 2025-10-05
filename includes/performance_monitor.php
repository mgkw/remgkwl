<?php
/**
 * نظام مراقبة الأداء
 */

class PerformanceMonitor {
    private static $start_time;
    private static $queries = [];
    private static $memory_usage = [];
    
    public static function start() {
        self::$start_time = microtime(true);
        self::$memory_usage['start'] = memory_get_usage();
    }
    
    public static function logQuery($sql, $time) {
        self::$queries[] = [
            'sql' => $sql,
            'time' => $time,
            'memory' => memory_get_usage()
        ];
    }
    
    public static function getReport() {
        $total_time = microtime(true) - self::$start_time;
        $memory_peak = memory_get_peak_usage();
        $memory_current = memory_get_usage();
        
        return [
            'total_time' => $total_time,
            'memory_peak' => $memory_peak,
            'memory_current' => $memory_current,
            'queries_count' => count(self::$queries),
            'queries' => self::$queries
        ];
    }
    
    public static function isSlow($threshold = 2.0) {
        $total_time = microtime(true) - self::$start_time;
        return $total_time > $threshold;
    }
}

// بدء المراقبة
PerformanceMonitor::start();
?>