<?php
require_once 'config/database.php';
// Composer autoload for Dompdf & PhpSpreadsheet
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
} else {
    error_log('Composer autoload not found: vendor/autoload.php');
}

class AnalyticsProcessor {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    // Update daily analytics
    public function updateDailyAnalytics($user_id, $date = null) {
        if (!$date) {
            $date = date('Y-m-d');
        }
        
        try {
            // Calculate statistics for the day
            $query = "
                SELECT 
                    COUNT(*) as sms_sent,
                    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sms_delivered,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as sms_failed,
                    SUM(cost) as total_cost
                FROM sms_logs 
                WHERE user_id = :user_id 
                AND DATE(sent_at) = :date
            ";
            
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->bindParam(':date', $date);
            $stmt->execute();
            $sms_stats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get balance transactions
            $balance_query = "
                SELECT 
                    SUM(CASE WHEN transaction_type = 'credit' THEN amount ELSE 0 END) as balance_added,
                    SUM(CASE WHEN transaction_type = 'sms_charge' THEN amount ELSE 0 END) as balance_used
                FROM balance_history 
                WHERE user_id = :user_id 
                AND DATE(created_at) = :date
            ";
            
            $balance_stmt = $this->db->prepare($balance_query);
            $balance_stmt->bindParam(':user_id', $user_id);
            $balance_stmt->bindParam(':date', $date);
            $balance_stmt->execute();
            $balance_stats = $balance_stmt->fetch(PDO::FETCH_ASSOC);
            
            // Insert or update daily analytics
            $upsert_query = "
                INSERT INTO analytics_daily 
                (user_id, date, sms_sent, sms_delivered, sms_failed, total_cost, balance_added, balance_used)
                VALUES (:user_id, :date, :sms_sent, :sms_delivered, :sms_failed, :total_cost, :balance_added, :balance_used)
                ON DUPLICATE KEY UPDATE
                sms_sent = VALUES(sms_sent),
                sms_delivered = VALUES(sms_delivered),
                sms_failed = VALUES(sms_failed),
                total_cost = VALUES(total_cost),
                balance_added = VALUES(balance_added),
                balance_used = VALUES(balance_used)
            ";
            
            $upsert_stmt = $this->db->prepare($upsert_query);
            $upsert_stmt->bindParam(':user_id', $user_id);
            $upsert_stmt->bindParam(':date', $date);
            $upsert_stmt->bindParam(':sms_sent', $sms_stats['sms_sent'] ?? 0);
            $upsert_stmt->bindParam(':sms_delivered', $sms_stats['sms_delivered'] ?? 0);
            $upsert_stmt->bindParam(':sms_failed', $sms_stats['sms_failed'] ?? 0);
            $upsert_stmt->bindParam(':total_cost', $sms_stats['total_cost'] ?? 0);
            $upsert_stmt->bindParam(':balance_added', $balance_stats['balance_added'] ?? 0);
            $upsert_stmt->bindParam(':balance_used', $balance_stats['balance_used'] ?? 0);
            $upsert_stmt->execute();
            
            return true;
        } catch(PDOException $e) {
            error_log("Analytics Error: " . $e->getMessage());
            return false;
        }
    }
    
    // Get comprehensive dashboard statistics
    public function getDashboardStats($user_id, $period = '30days') {
        try {
            $date_range = $this->getDateRange($period);
            
            $stats = [
                'period' => $period,
                'date_range' => $date_range,
                'sms' => $this->getSMSStats($user_id, $date_range),
                'financial' => $this->getFinancialStats($user_id, $date_range),
                'performance' => $this->getPerformanceStats($user_id, $date_range),
                'top_contacts' => $this->getTopContacts($user_id, $date_range),
                'hourly_distribution' => $this->getHourlyDistribution($user_id, $date_range),
                'carrier_performance' => $this->getCarrierPerformance($user_id, $date_range)
            ];
            
            return $stats;
        } catch(PDOException $e) {
            error_log("Dashboard Stats Error: " . $e->getMessage());
            return [];
        }
    }
    
    private function getDateRange($period) {
        $end_date = date('Y-m-d');
        
        switch($period) {
            case '7days':
                $start_date = date('Y-m-d', strtotime('-7 days'));
                break;
            case '30days':
                $start_date = date('Y-m-d', strtotime('-30 days'));
                break;
            case '90days':
                $start_date = date('Y-m-d', strtotime('-90 days'));
                break;
            case 'month':
                $start_date = date('Y-m-01');
                break;
            case 'quarter':
                $quarter = ceil(date('n') / 3);
                $start_date = date('Y-m-d', mktime(0, 0, 0, ($quarter * 3) - 2, 1, date('Y')));
                break;
            case 'year':
                $start_date = date('Y-01-01');
                break;
            default:
                $start_date = date('Y-m-d', strtotime('-30 days'));
        }
        
        return ['start' => $start_date, 'end' => $end_date];
    }

    // Fetch basic user info for report headers
    private function getUserInfo($user_id) {
        try {
            $stmt = $this->db->prepare("SELECT username, email FROM users WHERE id = :user_id");
            $stmt->bindParam(':user_id', $user_id);
            $stmt->execute();
            $u = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$u) return ['username' => 'Unknown', 'email' => ''];
            return [
                'username' => (string)$u['username'],
                'email' => (string)$u['email'],
            ];
        } catch (PDOException $e) {
            error_log('getUserInfo error: ' . $e->getMessage());
            return ['username' => 'Unknown', 'email' => ''];
        }
    }
    
    private function getSMSStats($user_id, $date_range) {
        $query = "
            SELECT 
                COUNT(*) as total_sent,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                SUM(message_count) as total_sms_units,
                AVG(LENGTH(message)) as avg_message_length,
                COUNT(DISTINCT DATE(sent_at)) as active_days,
                COUNT(DISTINCT recipient) as unique_recipients
            FROM sms_logs 
            WHERE user_id = :user_id 
            AND DATE(sent_at) BETWEEN :start_date AND :end_date
        ";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':start_date', $date_range['start']);
        $stmt->bindParam(':end_date', $date_range['end']);
        $stmt->execute();
        
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Calculate delivery rate
        $delivery_rate = $result['total_sent'] > 0 
            ? round(($result['delivered'] / $result['total_sent']) * 100, 2) 
            : 0;
        
        return [
            'total_sent' => (int)$result['total_sent'],
            'delivered' => (int)$result['delivered'],
            'failed' => (int)$result['failed'],
            'delivery_rate' => $delivery_rate,
            'total_units' => (int)$result['total_sms_units'],
            'avg_length' => round($result['avg_message_length'] ?? 0),
            'active_days' => (int)$result['active_days'],
            'unique_recipients' => (int)$result['unique_recipients']
        ];
    }
    
    private function getFinancialStats($user_id, $date_range) {
        $query = "
            SELECT 
                SUM(CASE WHEN transaction_type = 'credit' THEN amount ELSE 0 END) as total_credit,
                SUM(CASE WHEN transaction_type = 'debit' THEN amount ELSE 0 END) as total_debit,
                SUM(CASE WHEN transaction_type = 'sms_charge' THEN amount ELSE 0 END) as total_sms_cost,
                COUNT(DISTINCT DATE(created_at)) as transaction_days
            FROM balance_history 
            WHERE user_id = :user_id 
            AND DATE(created_at) BETWEEN :start_date AND :end_date
        ";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':start_date', $date_range['start']);
        $stmt->bindParam(':end_date', $date_range['end']);
        $stmt->execute();
        
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        // Fallback: derive total SMS cost directly from logs when balance_history is empty
        $logsCostSql = "
            SELECT SUM(cost) as total_sms_cost_logs
            FROM sms_logs 
            WHERE user_id = :user_id 
            AND DATE(sent_at) BETWEEN :start_date AND :end_date
        ";
        $logsStmt = $this->db->prepare($logsCostSql);
        $logsStmt->bindParam(':user_id', $user_id);
        $logsStmt->bindParam(':start_date', $date_range['start']);
        $logsStmt->bindParam(':end_date', $date_range['end']);
        $logsStmt->execute();
        $logsCost = $logsStmt->fetch(PDO::FETCH_ASSOC);
        $total_sms_cost_final = (float)($result['total_sms_cost'] ?? 0);
        if ($total_sms_cost_final <= 0) {
            $total_sms_cost_final = (float)($logsCost['total_sms_cost_logs'] ?? 0);
        }
        
        // Get current balance
        $balance_query = "SELECT sms_balance FROM users WHERE id = :user_id";
        $balance_stmt = $this->db->prepare($balance_query);
        $balance_stmt->bindParam(':user_id', $user_id);
        $balance_stmt->execute();
        $balance = $balance_stmt->fetch(PDO::FETCH_ASSOC);
        
        // Calculate cost per SMS
        $sms_stats = $this->getSMSStats($user_id, $date_range);
        $cost_per_sms = $sms_stats['total_sent'] > 0 
            ? round($total_sms_cost_final / $sms_stats['total_sent'], 2) 
            : 0;
        
        return [
            'total_credit' => (float)$result['total_credit'],
            'total_debit' => (float)$result['total_debit'],
            'total_sms_cost' => $total_sms_cost_final,
            'current_balance' => (float)$balance['sms_balance'],
            'cost_per_sms' => $cost_per_sms,
            'transaction_days' => (int)$result['transaction_days']
        ];
    }
    
    private function getPerformanceStats($user_id, $date_range) {
        // Get daily trends
        $query = "
            SELECT 
                DATE(sent_at) as date,
                COUNT(*) as sent,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as delivered,
                SUM(cost) as daily_cost
            FROM sms_logs 
            WHERE user_id = :user_id 
            AND DATE(sent_at) BETWEEN :start_date AND :end_date
            GROUP BY DATE(sent_at)
            ORDER BY date
        ";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':start_date', $date_range['start']);
        $stmt->bindParam(':end_date', $date_range['end']);
        $stmt->execute();
        
        $daily_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Calculate performance metrics
        $total_sent = array_sum(array_column($daily_data, 'sent'));
        $total_delivered = array_sum(array_column($daily_data, 'delivered'));
        
        $avg_daily_sent = count($daily_data) > 0 ? round($total_sent / count($daily_data)) : 0;
        $peak_day = $daily_data ? max(array_column($daily_data, 'sent')) : 0;
        
        // Find peak day
        $peak_date = '';
        foreach($daily_data as $day) {
            if ($day['sent'] == $peak_day) {
                $peak_date = $day['date'];
                break;
            }
        }
        
        return [
            'daily_trends' => $daily_data,
            'avg_daily_sent' => $avg_daily_sent,
            'peak_day' => [
                'date' => $peak_date,
                'sent' => $peak_day
            ],
            'consistency_score' => $this->calculateConsistencyScore($daily_data)
        ];
    }
    
    private function calculateConsistencyScore($daily_data) {
        if (count($daily_data) < 2) return 100;
        
        $sent_values = array_column($daily_data, 'sent');
        $mean = array_sum($sent_values) / count($sent_values);
        
        $variance = 0;
        foreach ($sent_values as $value) {
            $variance += pow($value - $mean, 2);
        }
        $variance /= count($sent_values);
        
        $std_dev = sqrt($variance);
        $cv = ($mean > 0) ? ($std_dev / $mean) * 100 : 0;
        
        // Convert to 0-100 score (lower CV = better consistency)
        $score = max(0, 100 - min($cv, 100));
        return round($score);
    }
    
    private function getTopContacts($user_id, $date_range, $limit = 10) {
        $query = "
            SELECT 
                recipient,
                COUNT(*) as message_count,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as delivered_count,
                SUM(cost) as total_cost
            FROM sms_logs 
            WHERE user_id = :user_id 
            AND DATE(sent_at) BETWEEN :start_date AND :end_date
            GROUP BY recipient
            ORDER BY message_count DESC
            LIMIT :limit
        ";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':start_date', $date_range['start']);
        $stmt->bindParam(':end_date', $date_range['end']);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    private function getHourlyDistribution($user_id, $date_range) {
        $query = "
            SELECT 
                HOUR(sent_at) as hour,
                DAYOFWEEK(sent_at) as day_of_week,
                COUNT(*) as sent_count,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as delivered_count
            FROM sms_logs 
            WHERE user_id = :user_id 
            AND DATE(sent_at) BETWEEN :start_date AND :end_date
            GROUP BY HOUR(sent_at), DAYOFWEEK(sent_at)
            ORDER BY day_of_week, hour
        ";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':start_date', $date_range['start']);
        $stmt->bindParam(':end_date', $date_range['end']);
        $stmt->execute();
        
        $raw_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Structure data for heatmap
        $heatmap = [];
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        
        for ($day = 0; $day < 7; $day++) {
            $heatmap[$days[$day]] = [];
            for ($hour = 0; $hour < 24; $hour++) {
                $heatmap[$days[$day]][$hour] = 0;
            }
        }
        
        foreach ($raw_data as $row) {
            $day_name = $days[$row['day_of_week'] - 1];
            $heatmap[$day_name][$row['hour']] = (int)$row['sent_count'];
        }
        
        return $heatmap;
    }
    
    private function getCarrierPerformance($user_id, $date_range) {
        // This would typically use phone number prefixes to identify carriers
        // For now, using country code as placeholder
        $query = "
            SELECT 
                SUBSTRING(recipient, 1, 3) as country_prefix,
                COUNT(*) as total_sent,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as delivered,
                AVG(TIMESTAMPDIFF(SECOND, sent_at, NOW())) as avg_response_time
            FROM sms_logs 
            WHERE user_id = :user_id 
            AND DATE(sent_at) BETWEEN :start_date AND :end_date
            AND recipient LIKE '+%'
            GROUP BY SUBSTRING(recipient, 1, 3)
            ORDER BY total_sent DESC
        ";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':start_date', $date_range['start']);
        $stmt->bindParam(':end_date', $date_range['end']);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Generate comprehensive report
    public function generateReport($user_id, $report_type, $params = []) {
        switch($report_type) {
            case 'monthly_performance':
                return $this->generateMonthlyPerformanceReport($user_id, $params);
            case 'financial_summary':
                return $this->generateFinancialSummaryReport($user_id, $params);
            case 'campaign_analysis':
                return $this->generateCampaignAnalysisReport($user_id, $params);
            case 'contact_engagement':
                return $this->generateContactEngagementReport($user_id, $params);
            default:
                return $this->generateComprehensiveReport($user_id, $params);
        }
    }
    
    private function generateMonthlyPerformanceReport($user_id, $params) {
        $months = isset($params['months']) ? $params['months'] : 6;
        $end_date = date('Y-m-d');
        $start_date = date('Y-m-d', strtotime("-$months months"));
        
        $query = "
            SELECT 
                DATE_FORMAT(sent_at, '%Y-%m') as month,
                COUNT(*) as total_sent,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as delivered,
                SUM(cost) as total_cost,
                COUNT(DISTINCT recipient) as unique_recipients,
                AVG(LENGTH(message)) as avg_message_length
            FROM sms_logs 
            WHERE user_id = :user_id 
            AND DATE(sent_at) BETWEEN :start_date AND :end_date
            GROUP BY DATE_FORMAT(sent_at, '%Y-%m')
            ORDER BY month
        ";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':start_date', $start_date);
        $stmt->bindParam(':end_date', $end_date);
        $stmt->execute();
        
        $monthly_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Calculate trends
        $trends = [];
        if (count($monthly_data) > 1) {
            for ($i = 1; $i < count($monthly_data); $i++) {
                $current = $monthly_data[$i];
                $previous = $monthly_data[$i - 1];
                
                $sent_growth = $previous['total_sent'] > 0 
                    ? (($current['total_sent'] - $previous['total_sent']) / $previous['total_sent']) * 100 
                    : 0;
                
                $cost_growth = $previous['total_cost'] > 0 
                    ? (($current['total_cost'] - $previous['total_cost']) / $previous['total_cost']) * 100 
                    : 0;
                
                $trends[$current['month']] = [
                    'sent_growth' => round($sent_growth, 2),
                    'cost_growth' => round($cost_growth, 2),
                    'efficiency_change' => $this->calculateEfficiencyChange($current, $previous)
                ];
            }
        }
        
        return [
            'report_type' => 'monthly_performance',
            'period' => $months . ' months',
            'data' => $monthly_data,
            'trends' => $trends,
            'summary' => $this->calculateMonthlySummary($monthly_data)
        ];
    }
    
    private function calculateEfficiencyChange($current, $previous) {
        $current_efficiency = $current['total_sent'] > 0 
            ? ($current['delivered'] / $current['total_sent']) * 100 
            : 0;
        
        $previous_efficiency = $previous['total_sent'] > 0 
            ? ($previous['delivered'] / $previous['total_sent']) * 100 
            : 0;
        
        return round($current_efficiency - $previous_efficiency, 2);
    }
    
    private function calculateMonthlySummary($monthly_data) {
        if (empty($monthly_data)) return [];
        
        $total_sent = array_sum(array_column($monthly_data, 'total_sent'));
        $total_delivered = array_sum(array_column($monthly_data, 'delivered'));
        $total_cost = array_sum(array_column($monthly_data, 'total_cost'));
        
        $avg_sent_per_month = count($monthly_data) > 0 
            ? round($total_sent / count($monthly_data)) 
            : 0;
        
        $avg_cost_per_month = count($monthly_data) > 0 
            ? round($total_cost / count($monthly_data), 2) 
            : 0;
        
        $avg_delivery_rate = $total_sent > 0 
            ? round(($total_delivered / $total_sent) * 100, 2) 
            : 0;
        
        return [
            'total_sent' => $total_sent,
            'total_delivered' => $total_delivered,
            'total_cost' => $total_cost,
            'avg_sent_per_month' => $avg_sent_per_month,
            'avg_cost_per_month' => $avg_cost_per_month,
            'avg_delivery_rate' => $avg_delivery_rate,
            'months_analyzed' => count($monthly_data)
        ];
    }

    // Fallback generators to avoid undefined method errors and provide usable exports
    private function generateComprehensiveReport($user_id, $params = []) {
        $period = isset($params['period']) ? $params['period'] : '30days';
        $range = $this->getDateRange($period);
        $stats = $this->getDashboardStats($user_id, $period);
        $user = $this->getUserInfo($user_id);

        // Flatten daily trends for exportable rows
        $daily = $this->getPerformanceStats($user_id, $range);
        $rows = [];
        foreach ($daily['daily_trends'] as $day) {
            $rows[] = [
                'date' => $day['date'],
                'sent' => (string)$day['sent'],
                'delivered' => (string)$day['delivered'],
                'daily_cost' => (string)($day['daily_cost'] ?? 0),
            ];
        }

        return [
            'title' => 'Comprehensive Report',
            'period' => $period,
            'date_range' => $range,
            'user' => $user,
            'generated_at' => date('c'),
            'summary' => $stats,
            'data' => $rows,
        ];
    }

    private function generateFinancialSummaryReport($user_id, $params = []) {
        $period = isset($params['period']) ? $params['period'] : '30days';
        $range = $this->getDateRange($period);
        $financial = $this->getFinancialStats($user_id, $range);
        $user = $this->getUserInfo($user_id);

        // Monthly cost breakdown from logs
        $end_date = $range['end'];
        $start_date = $range['start'];
        $query = "
            SELECT DATE_FORMAT(sent_at, '%Y-%m') AS month, SUM(cost) AS total_cost, COUNT(*) AS messages
            FROM sms_logs
            WHERE user_id = :user_id AND DATE(sent_at) BETWEEN :start_date AND :end_date
            GROUP BY DATE_FORMAT(sent_at, '%Y-%m')
            ORDER BY month
        ";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->bindParam(':start_date', $start_date);
        $stmt->bindParam(':end_date', $end_date);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'title' => 'Financial Summary',
            'period' => $period,
            'date_range' => $range,
            'user' => $user,
            'generated_at' => date('c'),
            'summary' => $financial,
            'data' => array_map(function($r){
                return [
                    'month' => $r['month'],
                    'messages' => (string)$r['messages'],
                    'total_cost' => (string)$r['total_cost'],
                ];
            }, $rows),
        ];
    }

    private function generateCampaignAnalysisReport($user_id, $params = []) {
        $period = isset($params['period']) ? $params['period'] : '30days';
        $range = $this->getDateRange($period);
        $top = $this->getTopContacts($user_id, $range, 50);
        $user = $this->getUserInfo($user_id);

        // Prepare exportable data
        $rows = [];
        foreach ($top as $c) {
            $rows[] = [
                'recipient' => $c['recipient'],
                'messages' => (string)$c['message_count'],
                'delivered' => (string)($c['delivered_count'] ?? 0),
                'total_cost' => (string)($c['total_cost'] ?? 0),
            ];
        }

        return [
            'title' => 'Campaign Analysis',
            'period' => $period,
            'date_range' => $range,
            'user' => $user,
            'generated_at' => date('c'),
            'summary' => [ 'top_contacts' => $top ],
            'data' => $rows,
        ];
    }

    private function generateContactEngagementReport($user_id, $params = []) {
        $period = isset($params['period']) ? $params['period'] : '30days';
        $range = $this->getDateRange($period);
        $top = $this->getTopContacts($user_id, $range, 100);
        $user = $this->getUserInfo($user_id);

        // Engagement ratio = delivered / messages
        $rows = [];
        foreach ($top as $c) {
            $messages = (int)$c['message_count'];
            $delivered = (int)($c['delivered_count'] ?? 0);
            $engagement = $messages > 0 ? round(($delivered / $messages) * 100, 2) : 0;
            $rows[] = [
                'recipient' => $c['recipient'],
                'messages' => (string)$messages,
                'delivered' => (string)$delivered,
                'engagement_percent' => (string)$engagement,
                'total_cost' => (string)($c['total_cost'] ?? 0),
            ];
        }

        return [
            'title' => 'Contact Engagement',
            'period' => $period,
            'date_range' => $range,
            'user' => $user,
            'generated_at' => date('c'),
            'summary' => [ 'contacts' => count($rows) ],
            'data' => $rows,
        ];
    }
    
    // Export report to various formats
    public function exportReport($report_data, $format = 'csv') {
        switch($format) {
            case 'csv':
                return $this->exportToCSV($report_data);
            case 'json':
                return $this->exportToJSON($report_data);
            case 'pdf':
                return $this->exportToPDF($report_data);
            case 'excel':
                return $this->exportToExcel($report_data);
            default:
                return $this->exportToCSV($report_data);
        }
    }
    
    private function exportToCSV($report_data) {
        $filename = "report_" . date('Y-m-d_H-i-s') . ".csv";
        
        // Create CSV content
        $csv = '';
        
        // Add headers
        if (isset($report_data['data']) && is_array($report_data['data'])) {
            if (!empty($report_data['data'])) {
                $headers = array_keys($report_data['data'][0]);
                $csv .= implode(',', $headers) . "\n";
                
                // Add data rows
                foreach ($report_data['data'] as $row) {
                    $csv .= implode(',', array_map(function($value) {
                        return '"' . str_replace('"', '""', $value) . '"';
                    }, $row)) . "\n";
                }
            }
        }
        
        return [
            'filename' => $filename,
            'content' => $csv,
            'mime_type' => 'text/csv'
        ];
    }
    
    private function exportToJSON($report_data) {
        $filename = "report_" . date('Y-m-d_H-i-s') . ".json";
        
        return [
            'filename' => $filename,
            'content' => json_encode($report_data, JSON_PRETTY_PRINT),
            'mime_type' => 'application/json'
        ];
    }

    // Basic HTML export as a PDF fallback (browser can "Save as PDF")
    private function exportToPDF($report_data) {
        $title = isset($report_data['title']) ? (string)$report_data['title'] : 'Report';
        $rows = (isset($report_data['data']) && is_array($report_data['data'])) ? $report_data['data'] : [];
        $user = isset($report_data['user']) && is_array($report_data['user']) ? $report_data['user'] : ['username' => '', 'email' => ''];
        $range = isset($report_data['date_range']) && is_array($report_data['date_range']) ? $report_data['date_range'] : ['start' => '', 'end' => ''];
        $generated = isset($report_data['generated_at']) ? (string)$report_data['generated_at'] : date('c');

        // Build HTML content for PDF rendering
        $safeTitle = htmlspecialchars($title);
        $safeUser = htmlspecialchars($user['username'] ?? '');
        $safeEmail = htmlspecialchars($user['email'] ?? '');
        $safeStart = htmlspecialchars($range['start'] ?? '');
        $safeEnd = htmlspecialchars($range['end'] ?? '');
        $safeGenerated = htmlspecialchars($generated);
        // Prepare summary metrics cards if available
        $summary = isset($report_data['summary']) && is_array($report_data['summary']) ? $report_data['summary'] : [];
        $cards = [];
        if (isset($summary['sms']) && is_array($summary['sms'])) {
            $s = $summary['sms'];
            $cards[] = ['label' => 'Total Sent', 'value' => (string)($s['total_sent'] ?? 0)];
            $cards[] = ['label' => 'Delivered', 'value' => (string)($s['delivered'] ?? 0)];
            $cards[] = ['label' => 'Failed', 'value' => (string)($s['failed'] ?? 0)];
            $cards[] = ['label' => 'Total Units', 'value' => (string)($s['total_units'] ?? 0)];
            $cards[] = ['label' => 'Unique Recipients', 'value' => (string)($s['unique_recipients'] ?? 0)];
        }
        if (isset($summary['financial']) && is_array($summary['financial'])) {
            $f = $summary['financial'];
            $cards[] = ['label' => 'Total SMS Cost', 'value' => number_format((float)($f['total_sms_cost'] ?? 0), 2)];
            $cards[] = ['label' => 'Cost per SMS', 'value' => number_format((float)($f['cost_per_sms'] ?? 0), 2)];
            $cards[] = ['label' => 'Current Balance', 'value' => (string)($f['current_balance'] ?? 0)];
        }

        $html = '<html><head><meta charset="utf-8"><title>' . $safeTitle . '</title>' .
                '<style>' .
                'body{font-family:Arial,sans-serif;margin:24px;padding-bottom:56px;color:#111827}' .
                'h1{margin:0 0 8px 0;text-align:center;font-size:22px}' .
                'table{border-collapse:collapse;width:100%}' .
                'th,td{border:1px solid #ddd;padding:8px}' .
                'th{background:#f3f4f6;text-align:left}' .
                '.meta{text-align:center;margin:6px 0 16px 0;font-size:12px;color:#374151}' .
                '.meta div{margin:2px 0}' .
                '.cards{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0 16px 0}' .
                '.card{flex:1 1 calc(33.333% - 8px);min-width:180px;box-sizing:border-box;border:1px solid #e5e7eb;border-radius:6px;padding:10px 12px;background:#fafafa}' .
                '.card .label{font-size:12px;color:#6b7280;margin-bottom:4px}' .
                '.card .value{font-size:16px;font-weight:bold;color:#111827}' .
                '.footer{position:fixed;bottom:16px;left:0;right:0;text-align:center;font-size:11px;color:#6b7280}' .
                '</style></head><body>' .
                '<h1>' . $safeTitle . '</h1>' .
                '<div class="meta">' .
                    '<div><strong>User:</strong> ' . $safeUser . ' (' . $safeEmail . ')</div>' .
                    '<div><strong>Date Range:</strong> ' . $safeStart . ' to ' . $safeEnd . '</div>' .
                    '<div><strong>Generated:</strong> ' . $safeGenerated . '</div>' .
                '</div>';
        if (!empty($cards)) {
            $html .= '<div class="cards">';
            foreach ($cards as $c) {
                $html .= '<div class="card"><div class="label">' . htmlspecialchars($c['label']) . '</div><div class="value">' . htmlspecialchars((string)$c['value']) . '</div></div>';
            }
            $html .= '</div>';
        }
        if (!empty($rows)) {
            $headers = array_keys($rows[0]);
            $html .= '<table><thead><tr>';
            foreach ($headers as $h) { $html .= '<th>' . htmlspecialchars((string)$h) . '</th>'; }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach ($headers as $h) {
                    $val = isset($row[$h]) ? (string)$row[$h] : '';
                    $html .= '<td>' . htmlspecialchars($val) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<p>No data to export.</p>';
        }
        $html .= '<div class="footer">Powered by Tech265 Ltd.</div></body></html>';

        // Render using Dompdf if available
        if (class_exists('Dompdf\\Dompdf')) {
            $dompdf = new \Dompdf\Dompdf();
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            $pdf = $dompdf->output();
            return [
                'filename' => 'report_' . date('Y-m-d_H-i-s') . '.pdf',
                'content' => $pdf,
                'mime_type' => 'application/pdf'
            ];
        }

        // Fallback to HTML export
        return [
            'filename' => 'report_' . date('Y-m-d_H-i-s') . '.html',
            'content' => $html,
            'mime_type' => 'text/html'
        ];
    }

    // Excel fallback using CSV content with Excel-compatible mime type
    private function exportToExcel($report_data) {
        $rows = (isset($report_data['data']) && is_array($report_data['data'])) ? $report_data['data'] : [];
        $headers = !empty($rows) ? array_keys($rows[0]) : [];

        if (class_exists('PhpOffice\\PhpSpreadsheet\\Spreadsheet')) {
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            // Write headers
            $col = 1; // A=1
            foreach ($headers as $h) {
                $sheet->setCellValueByColumnAndRow($col, 1, (string)$h);
                $col++;
            }
            // Write rows
            $rowNum = 2;
            foreach ($rows as $row) {
                $col = 1;
                foreach ($headers as $h) {
                    $val = isset($row[$h]) ? (string)$row[$h] : '';
                    $sheet->setCellValueByColumnAndRow($col, $rowNum, $val);
                    $col++;
                }
                $rowNum++;
            }
            // Output to memory
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            ob_start();
            $writer->save('php://output');
            $xlsx = ob_get_clean();
            return [
                'filename' => 'report_' . date('Y-m-d_H-i-s') . '.xlsx',
                'content' => $xlsx,
                'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            ];
        }

        // Fallback to CSV for Excel compatibility
        $csvExport = $this->exportToCSV($report_data);
        return [
            'filename' => 'report_' . date('Y-m-d_H-i-s') . '.xls',
            'content' => $csvExport['content'],
            'mime_type' => 'application/vnd.ms-excel'
        ];
    }
    
    // Get predictive insights
    public function getPredictiveInsights($user_id) {
        try {
            // Get last 90 days data
            $end_date = date('Y-m-d');
            $start_date = date('Y-m-d', strtotime('-90 days'));
            
            $query = "
                SELECT 
                    DATE(sent_at) as date,
                    COUNT(*) as sent_count,
                    SUM(cost) as daily_cost
                FROM sms_logs 
                WHERE user_id = :user_id 
                AND DATE(sent_at) BETWEEN :start_date AND :end_date
                GROUP BY DATE(sent_at)
                ORDER BY date
            ";
            
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->bindParam(':start_date', $start_date);
            $stmt->bindParam(':end_date', $end_date);
            $stmt->execute();
            
            $daily_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if (count($daily_data) < 7) {
                return [
                    'insights' => [],
                    'message' => 'Insufficient data for predictive insights'
                ];
            }
            
            $sent_counts = array_column($daily_data, 'sent_count');
            $dates = array_column($daily_data, 'date');
            
            // Calculate moving average
            $moving_avg = $this->calculateMovingAverage($sent_counts, 7);
            
            // Predict next 7 days
            $predictions = $this->predictNextValues($sent_counts, 7);
            
            // Calculate burn rate
            $burn_rate = $this->calculateBurnRate($user_id);
            
            return [
                'insights' => [
                    'trend' => $this->analyzeTrend($sent_counts),
                    'seasonality' => $this->detectSeasonality($sent_counts),
                    'peak_hours' => $this->predictPeakHours($user_id),
                    'burn_rate_analysis' => $burn_rate,
                    'recommendations' => $this->generateRecommendations($sent_counts, $burn_rate),
                    'predictions' => [
                        'next_7_days' => $predictions,
                        'confidence' => $this->calculatePredictionConfidence($sent_counts)
                    ]
                ],
                'data_points' => count($daily_data)
            ];
            
        } catch(PDOException $e) {
            error_log("Predictive Insights Error: " . $e->getMessage());
            return ['insights' => [], 'error' => 'Unable to generate insights'];
        }
    }
    
    private function calculateMovingAverage($values, $window) {
        $moving_avg = [];
        $count = count($values);
        
        for ($i = 0; $i < $count; $i++) {
            if ($i < $window - 1) {
                $moving_avg[] = null;
            } else {
                $sum = 0;
                for ($j = 0; $j < $window; $j++) {
                    $sum += $values[$i - $j];
                }
                $moving_avg[] = round($sum / $window, 2);
            }
        }
        
        return $moving_avg;
    }
    
    private function predictNextValues($values, $periods) {
        // Simple linear regression for prediction
        $count = count($values);
        if ($count < 2) return [];
        
        $x = range(1, $count);
        $y = $values;
        
        // Calculate slope and intercept
        $sum_x = array_sum($x);
        $sum_y = array_sum($y);
        $sum_xy = 0;
        $sum_x2 = 0;
        
        for ($i = 0; $i < $count; $i++) {
            $sum_xy += $x[$i] * $y[$i];
            $sum_x2 += $x[$i] * $x[$i];
        }
        
        $slope = ($count * $sum_xy - $sum_x * $sum_y) / ($count * $sum_x2 - $sum_x * $sum_x);
        $intercept = ($sum_y - $slope * $sum_x) / $count;
        
        // Predict next values
        $predictions = [];
        for ($i = 1; $i <= $periods; $i++) {
            $predictions[] = max(0, round($intercept + $slope * ($count + $i)));
        }
        
        return $predictions;
    }
    
    private function calculateBurnRate($user_id) {
        // Get current balance and usage rate
        $query = "
            SELECT sms_balance FROM users WHERE id = :user_id
        ";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        $balance = $stmt->fetch(PDO::FETCH_ASSOC)['sms_balance'];
        
        // Get average daily usage for last 30 days
        $usage_query = "
            SELECT AVG(daily_cost) as avg_daily_cost 
            FROM (
                SELECT DATE(sent_at) as date, SUM(cost) as daily_cost
                FROM sms_logs 
                WHERE user_id = :user_id 
                AND sent_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                GROUP BY DATE(sent_at)
            ) daily_stats
        ";
        
        $usage_stmt = $this->db->prepare($usage_query);
        $usage_stmt->bindParam(':user_id', $user_id);
        $usage_stmt->execute();
        $avg_daily_cost = $usage_stmt->fetch(PDO::FETCH_ASSOC)['avg_daily_cost'] ?? 0;
        
        if ($avg_daily_cost <= 0) {
            return [
                'current_balance' => $balance,
                'avg_daily_usage' => 0,
                'days_remaining' => '∞',
                'status' => 'low_usage'
            ];
        }
        
        $days_remaining = floor($balance / $avg_daily_cost);
        
        $status = 'good';
        if ($days_remaining < 7) {
            $status = 'critical';
        } elseif ($days_remaining < 30) {
            $status = 'warning';
        }
        
        return [
            'current_balance' => $balance,
            'avg_daily_usage' => round($avg_daily_cost, 2),
            'days_remaining' => $days_remaining,
            'status' => $status,
            'recommended_topup' => $this->calculateRecommendedTopup($avg_daily_cost, $days_remaining)
        ];
    }
    
    private function calculateRecommendedTopup($avg_daily_usage, $days_remaining) {
        $recommended_days = 60; // Recommend maintaining 60 days of balance
        
        if ($days_remaining >= $recommended_days) {
            return 0;
        }
        
        $deficit = $recommended_days - $days_remaining;
        return round($deficit * $avg_daily_usage);
    }
    
    private function analyzeTrend($values) {
        $count = count($values);
        if ($count < 2) return 'insufficient_data';
        
        // Simple trend analysis
        $first_half = array_slice($values, 0, floor($count / 2));
        $second_half = array_slice($values, floor($count / 2));
        
        $avg_first = array_sum($first_half) / count($first_half);
        $avg_second = array_sum($second_half) / count($second_half);
        
        $trend_percentage = (($avg_second - $avg_first) / ($avg_first ?: 1)) * 100;
        
        if (abs($trend_percentage) < 5) {
            return 'stable';
        } elseif ($trend_percentage > 10) {
            return 'growing_rapidly';
        } elseif ($trend_percentage > 0) {
            return 'growing';
        } elseif ($trend_percentage < -10) {
            return 'declining_rapidly';
        } else {
            return 'declining';
        }
    }
    
    private function detectSeasonality($values) {
        // Simple seasonality detection (weekly patterns)
        $count = count($values);
        if ($count < 14) return 'insufficient_data';
        
        $weekly_avg = [];
        for ($i = 0; $i < 7; $i++) {
            $weekly_avg[$i] = 0;
            $week_count = 0;
            
            for ($j = $i; $j < $count; $j += 7) {
                $weekly_avg[$i] += $values[$j];
                $week_count++;
            }
            
            if ($week_count > 0) {
                $weekly_avg[$i] /= $week_count;
            }
        }
        
        $max_diff = max($weekly_avg) - min($weekly_avg);
        $avg_value = array_sum($weekly_avg) / 7;
        
        $variation = ($avg_value > 0) ? ($max_diff / $avg_value) * 100 : 0;
        
        if ($variation > 50) {
            return 'high_seasonality';
        } elseif ($variation > 20) {
            return 'moderate_seasonality';
        } else {
            return 'low_seasonality';
        }
    }
    
    private function predictPeakHours($user_id) {
        $query = "
            SELECT 
                HOUR(sent_at) as hour,
                COUNT(*) as message_count,
                AVG(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as delivery_rate
            FROM sms_logs 
            WHERE user_id = :user_id 
            AND sent_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY HOUR(sent_at)
            ORDER BY message_count DESC
            LIMIT 3
        ";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    private function generateRecommendations($usage_data, $burn_rate) {
        $recommendations = [];
        
        // Usage pattern recommendations
        $avg_usage = array_sum($usage_data) / count($usage_data);
        $max_usage = max($usage_data);
        $min_usage = min($usage_data);
        
        if ($max_usage > ($avg_usage * 2)) {
            $recommendations[] = [
                'type' => 'usage_pattern',
                'message' => 'Consider distributing your SMS sending more evenly throughout the month to avoid peaks',
                'priority' => 'medium'
            ];
        }
        
        // Burn rate recommendations
        if ($burn_rate['status'] == 'critical') {
            $recommendations[] = [
                'type' => 'balance',
                'message' => 'Your balance is critically low. Top up immediately to avoid service interruption.',
                'priority' => 'high',
                'action' => 'topup',
                'amount' => $burn_rate['recommended_topup']
            ];
        } elseif ($burn_rate['status'] == 'warning') {
            $recommendations[] = [
                'type' => 'balance',
                'message' => 'Consider topping up your balance to maintain uninterrupted service.',
                'priority' => 'medium',
                'action' => 'suggest_topup',
                'amount' => $burn_rate['recommended_topup']
            ];
        }
        
        // Efficiency recommendations
        if (count($usage_data) > 10) {
            $trend = $this->analyzeTrend($usage_data);
            if ($trend == 'declining' || $trend == 'declining_rapidly') {
                $recommendations[] = [
                    'type' => 'engagement',
                    'message' => 'SMS sending volume is declining. Consider reviewing your messaging strategy.',
                    'priority' => 'medium',
                    'action' => 'review_strategy'
                ];
            }
        }
        
        return $recommendations;
    }
    
    private function calculatePredictionConfidence($values) {
        $count = count($values);
        if ($count < 10) return 'low';
        
        // Calculate coefficient of variation
        $mean = array_sum($values) / $count;
        $variance = 0;
        
        foreach ($values as $value) {
            $variance += pow($value - $mean, 2);
        }
        $variance /= $count;
        $std_dev = sqrt($variance);
        
        $cv = ($mean > 0) ? ($std_dev / $mean) * 100 : 0;
        
        if ($cv < 20) return 'high';
        if ($cv < 50) return 'medium';
        return 'low';
    }
}

// Initialize Analytics Processor
$analytics = new AnalyticsProcessor($db);
?>