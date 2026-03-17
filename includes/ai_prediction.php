<?php
// includes/ai_prediction.php

class DiseaseForecaster {
    private $apiKey = '3373c55570a873028ebb5d50d43b98fb';
    private $city = 'Manila,PH';

    public function __construct($location = null) {
        if ($location) {
            $this->city = $location;
        }
    }

    // 1. Fetch Live Weather Data
    public function getWeatherData() {
        $url = "http://api.openweathermap.org/data/2.5/weather?q={$this->city}&units=metric&appid={$this->apiKey}";
        
        // Suppress errors and use fallback data if offline
        $json = @file_get_contents($url);
        
        if ($json === FALSE) {
            // Fallback (Simulation Mode) for Localhost development
            return [
                'temp' => 31,     // Assume hot
                'humidity' => 85, // Assume humid
                'pressure' => 1013,
                'wind_speed' => 5.2,
                'desc' => 'scattered clouds',
                'offline' => true
            ];
        }

        $data = json_decode($json, true);
        return [
            'temp' => $data['main']['temp'],
            'humidity' => $data['main']['humidity'],
            'pressure' => $data['main']['pressure'] ?? null,
            'wind_speed' => $data['wind']['speed'] ?? null,
            'desc' => $data['weather'][0]['description'],
            'offline' => false
        ];
    }

    // 2. The AI Prediction Logic (Decision Tree Simulation)
    public function predictRisk($weather, $location = '') {
        $temp = $weather['temp'];
        $hum = $weather['humidity'];
        $location = strtolower($location);
        
        $risks = [];

        // Location-specific disease risks
        if (strpos($location, 'kenya') !== false || strpos($location, 'africa') !== false) {
            // African-specific diseases
            if ($hum > 70 && $temp > 25) {
                $risks[] = [
                    'disease' => 'Maize Lethal Necrosis',
                    'probability' => 80,
                    'reason' => 'High humidity and warm temperatures favor maize lethal necrosis virus in East Africa.',
                    'action' => 'Use certified seeds and apply insecticide for vector control.'
                ];
            }
            if ($temp > 30 && $hum < 50) {
                $risks[] = [
                    'disease' => 'Army Worm Infestation',
                    'probability' => 70,
                    'reason' => 'Dry, hot conditions trigger army worm migrations in African regions.',
                    'action' => 'Monitor fields regularly and apply biological controls.'
                ];
            }
        } elseif (strpos($location, 'philippines') !== false || strpos($location, 'asia') !== false) {
            // Asian-specific diseases
            if ($hum > 85 && $temp > 28) {
                $risks[] = [
                    'disease' => 'Rice Tungro Disease',
                    'probability' => 75,
                    'reason' => 'High humidity and temperature create ideal conditions for tungro virus in Southeast Asia.',
                    'action' => 'Use resistant varieties and control leafhopper vectors.'
                ];
            }
        }

        // Universal rules (existing)
        // RULE 1: Fungal Diseases (Love High Humidity + Moderate Heat)
        if ($hum > 80 && $temp > 24 && $temp < 32) {
            $risks[] = [
                'disease' => 'Rice Blast / Fungal Rot',
                'probability' => 85,
                'reason' => 'Extreme humidity (>80%) creates perfect fungal breeding ground.',
                'action' => 'Apply preventive fungicide spray immediately.'
            ];
        }

        // RULE 2: Bacterial Wilt (Loves High Heat + Moisture)
        if ($temp > 32 && $hum > 70) {
            $risks[] = [
                'disease' => 'Bacterial Wilt',
                'probability' => 75,
                'reason' => 'High heat combined with moisture triggers bacterial growth.',
                'action' => 'Ensure proper drainage and avoid nitrogen fertilizer.'
            ];
        }

        // RULE 3: Powdery Mildew (Loves Dry Heat after Rain)
        if ($hum < 60 && $temp > 28) {
            $risks[] = [
                'disease' => 'Powdery Mildew',
                'probability' => 60,
                'reason' => 'Dry, warm air favors spore dispersal.',
                'action' => 'Monitor lower leaves for white dust.'
            ];
        }

        // Default: Low Risk
        if (empty($risks)) {
            return [
                'status' => 'safe',
                'message' => 'Conditions are optimal. Low disease risk detected.',
                'color' => 'success'
            ];
        }

        // Return the highest risk
        return [
            'status' => 'danger',
            'data' => $risks[0], // Return the top match
            'color' => 'danger'
        ];
    }
}
?>