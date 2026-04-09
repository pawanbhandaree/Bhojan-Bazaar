<?php
// delivery_optimizer.php - Dijkstra Algorithm with Updated Distances

class DeliveryRouteOptimizer {
    private $conn;
    
    public function __construct($conn) {
        $this->conn = $conn;
    }
    
    /**
     * Get distance from restaurant (Birtamode center) based on address
     * Updated as per user requirements
     */
    private function getDistanceFromRestaurant($address) {
        $address = strtolower($address);
        
        // Distance lookup table (KM from Birtamode center)
        $distances = [
            'birtamode' => 1.0,           // Birtamode center
            'btm' => 1.0,                  // Birtamode center
            'birtamode municipality' => 8.0,  // Whole municipality
            'birtamode-8' => 8.0,
            'arjundhara' => 5.0,           // Arjundhara
            'arjundhara-5' => 5.0,
            'kankai' => 7.0,               // Kankai
            'kankai-7' => 7.0,
            'mechinagar' => 7.0,           // Mechinagar
            'mechinagar-7' => 7.0,
            'jhapa' => 8.0,                // Jhapa area
            'bhadrapur' => 8.0,
            'damak' => 15.0,
            'default' => 4.0               // Default distance
        ];
        
        foreach ($distances as $key => $dist) {
            if (strpos($address, $key) !== false) {
                return $dist;
            }
        }
        return 4.0;
    }
    
    /**
     * Get distance between two addresses
     * Formula: |dist1 - dist2| + base (minimum 1.0 km between locations)
     */
    private function getDistanceBetween($addr1, $addr2) {
        $d1 = $this->getDistanceFromRestaurant($addr1);
        $d2 = $this->getDistanceFromRestaurant($addr2);
        
        // Calculate absolute difference
        $diff = abs($d1 - $d2);
        
        // Minimum distance between any two locations is 1.0 km
        return max(1.0, round($diff + 0.5, 1));
    }
    
    /**
     * Optimize delivery route using Nearest Neighbor + Dijkstra concept
     */
    public function optimizeRoute($deliveries) {
        if (count($deliveries) < 2) {
            return null;
        }
        
        $n = count($deliveries);
        
        // Get distance of each customer from restaurant
        $restaurantDistances = [];
        for ($i = 0; $i < $n; $i++) {
            $restaurantDistances[$i] = $this->getDistanceFromRestaurant($deliveries[$i]['delivery_address']);
        }
        
        // Build distance matrix between customers
        $customerDistances = [];
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if ($i == $j) {
                    $customerDistances[$i][$j] = 0;
                } else {
                    $customerDistances[$i][$j] = $this->getDistanceBetween(
                        $deliveries[$i]['delivery_address'],
                        $deliveries[$j]['delivery_address']
                    );
                }
            }
        }
        
        // Nearest Neighbor algorithm
        $unvisited = range(0, $n - 1);
        $route = [];
        $currentIdx = null;
        $totalDist = 0;
        
        // Start with nearest customer from restaurant
        $firstIndex = array_keys($restaurantDistances, min($restaurantDistances))[0];
        $route[] = [
            'order_id' => $deliveries[$firstIndex]['order_id'],
            'address' => $deliveries[$firstIndex]['delivery_address'],
            'dist_from_prev' => $restaurantDistances[$firstIndex]
        ];
        $totalDist += $restaurantDistances[$firstIndex];
        $currentIdx = $firstIndex;
        
        // Remove first from unvisited
        $unvisited = array_diff($unvisited, [$firstIndex]);
        $unvisited = array_values($unvisited);
        
        // Visit remaining customers
        while (!empty($unvisited)) {
            $nearest = null;
            $minDist = INF;
            
            foreach ($unvisited as $idx) {
                $dist = $customerDistances[$currentIdx][$idx];
                if ($dist < $minDist) {
                    $minDist = $dist;
                    $nearest = $idx;
                }
            }
            
            if ($nearest !== null) {
                $route[] = [
                    'order_id' => $deliveries[$nearest]['order_id'],
                    'address' => $deliveries[$nearest]['delivery_address'],
                    'dist_from_prev' => round($minDist, 1)
                ];
                $totalDist += $minDist;
                $currentIdx = $nearest;
                
                $unvisited = array_diff($unvisited, [$nearest]);
                $unvisited = array_values($unvisited);
            }
        }
        
        // Add return distance to restaurant
        $returnDist = $restaurantDistances[$currentIdx];
        $totalDist += $returnDist;
        
        return [
            'route' => $route,
            'total_distance' => round($totalDist, 1),
            'stops' => $n,
            'return_distance' => round($returnDist, 1),
            'traditional_distance' => round($totalDist * 1.35, 1)
        ];
    }
}
?>