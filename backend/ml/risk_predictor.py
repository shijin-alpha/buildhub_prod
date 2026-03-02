"""
Risk Predictor Module for Real-time Risk Assessment

This module provides the interface for loading trained models and making predictions
on new construction project data.
"""

import joblib
import numpy as np
import pandas as pd
import json
import os
from typing import Dict, Tuple, Optional

class ConstructionRiskPredictor:
    """
    Real-time risk predictor for construction projects.
    Loads trained models and provides risk assessment with explanations.
    """
    
    def __init__(self, models_dir=None):
        if models_dir is None:
            # Get the directory where this script is located
            script_dir = os.path.dirname(os.path.abspath(__file__))
            models_dir = os.path.join(script_dir, 'models')
        self.models_dir = models_dir
        self.cost_model = None
        self.cost_scaler = None
        self.time_model = None
        self.time_scaler = None
        self.metadata = None
        self.is_loaded = False
        
    def load_models(self):
        """Load all trained models and metadata."""
        try:
            # Load cost overrun model
            cost_model_path = os.path.join(self.models_dir, 'cost_overrun_risk_model.pkl')
            if os.path.exists(cost_model_path):
                self.cost_model = joblib.load(cost_model_path)
            else:
                return False
            
            # Load cost scaler (if exists)
            cost_scaler_path = os.path.join(self.models_dir, 'cost_overrun_scaler.pkl')
            if os.path.exists(cost_scaler_path):
                self.cost_scaler = joblib.load(cost_scaler_path)
            
            # Load time delay model
            time_model_path = os.path.join(self.models_dir, 'time_delay_risk_model.pkl')
            if os.path.exists(time_model_path):
                self.time_model = joblib.load(time_model_path)
            else:
                return False
            
            # Load time scaler (if exists)
            time_scaler_path = os.path.join(self.models_dir, 'time_delay_scaler.pkl')
            if os.path.exists(time_scaler_path):
                self.time_scaler = joblib.load(time_scaler_path)
            
            # Load metadata
            metadata_path = os.path.join(self.models_dir, 'model_metadata.json')
            if os.path.exists(metadata_path):
                with open(metadata_path, 'r') as f:
                    self.metadata = json.load(f)
            else:
                return False
            
            self.is_loaded = True
            return True
            
        except Exception as e:
            return False
    
    def convert_form_to_features(self, form_data: Dict) -> Tuple[Optional[np.ndarray], Optional[np.ndarray]]:
        """
        Convert homeowner custom request form data to ML features.
        
        Args:
            form_data: Dictionary containing form inputs
            
        Returns:
            Tuple of (cost_features, time_features) as numpy arrays
        """
        try:
            # Ensure models are loaded
            if not self.is_loaded:
                if not self.load_models():
                    return None, None
            
            # Extract and validate required fields
            plot_size = float(form_data.get('plot_size_sqft', 0))
            building_size = float(form_data.get('building_size_sqft', 0))
            num_floors = int(form_data.get('num_floors', 1))
            budget_amount = float(form_data.get('budget_amount', 0))
            num_bedrooms = int(form_data.get('num_bedrooms', 2))
            num_bathrooms = int(form_data.get('num_bathrooms', 1))
            
            # Calculate derived features
            budget_per_sqft = budget_amount / building_size if building_size > 0 else 0
            total_rooms = num_bedrooms + num_bathrooms + 2  # +2 for kitchen and living room
            
            # Map categorical features to codes (based on dataset analysis)
            plot_shape_map = {'rectangular': 0, 'square': 1, 'irregular': 2, 'l_shaped': 3}
            topography_map = {'flat': 0, 'gentle_slope': 1, 'steep_slope': 2, 'hilly': 3}
            design_style_map = {'modern': 0, 'traditional': 1, 'contemporary': 2, 'colonial': 3}
            
            plot_shape_code = plot_shape_map.get(form_data.get('plot_shape', 'rectangular'), 0)
            topography_code = topography_map.get(form_data.get('topography', 'flat'), 0)
            design_style_code = design_style_map.get(form_data.get('design_style', 'modern'), 0)
            
            # Estimate complexity and customization based on form inputs
            customization_level = min(4, len([x for x in [
                form_data.get('special_features', ''),
                form_data.get('custom_requirements', ''),
                form_data.get('architectural_preferences', '')
            ] if x]))
            
            design_complexity_score = min(15, (
                num_floors * 2 +
                customization_level * 2 +
                (1 if form_data.get('basement', False) else 0) +
                (1 if form_data.get('terrace', False) else 0) +
                (1 if form_data.get('parking', False) else 0)
            ))
            
            development_constraint_level = min(3, (
                (1 if form_data.get('site_access_difficult', False) else 0) +
                (1 if form_data.get('utility_connections_needed', False) else 0) +
                (1 if form_data.get('soil_issues', False) else 0)
            ))
            
            # Get expected feature order from metadata
            cost_features_order = self.metadata.get('cost_features', [])
            time_features_order = self.metadata.get('time_features', [])
            
            # Create feature dictionaries
            cost_feature_dict = {
                'plot_size_sqft': plot_size,
                'building_size_sqft': building_size,
                'num_floors': num_floors,
                'budget_amount': budget_amount,
                'budget_per_sqft': budget_per_sqft,
                'plot_shape_code': plot_shape_code,
                'topography_code': topography_code,
                'num_bedrooms': num_bedrooms,
                'num_bathrooms': num_bathrooms,
                'total_rooms': total_rooms,
                'design_style_code': design_style_code,
                'customization_level': customization_level,
                'design_complexity_score': design_complexity_score,
                'development_constraint_level': development_constraint_level
            }
            
            # Prepare time delay features
            planned_duration_months = max(6, min(36, 
                building_size / 100 + num_floors * 2 + customization_level
            ))
            
            site_difficulty_score = min(10, (
                topography_code * 2 +
                development_constraint_level * 2 +
                (1 if form_data.get('remote_location', False) else 0)
            ))
            
            time_feature_dict = {
                'plot_size_sqft': plot_size,
                'building_size_sqft': building_size,
                'num_floors': num_floors,
                'planned_duration_months': planned_duration_months,
                'plot_shape_code': plot_shape_code,
                'topography_code': topography_code,
                'design_complexity_score': design_complexity_score,
                'customization_level': customization_level,
                'site_difficulty_score': site_difficulty_score
            }
            
            # Create feature arrays in the correct order with proper DataFrame structure
            cost_features = pd.DataFrame([
                [cost_feature_dict.get(feature, 0) for feature in cost_features_order]
            ], columns=cost_features_order)
            
            time_features = pd.DataFrame([
                [time_feature_dict.get(feature, 0) for feature in time_features_order]
            ], columns=time_features_order)
            
            return cost_features, time_features
            
        except Exception as e:
            return None, None
    
    def predict_risks(self, form_data: Dict) -> Dict:
        """
        Predict both cost overrun and time delay risks with explanations.
        
        Args:
            form_data: Dictionary containing form inputs
            
        Returns:
            Dictionary containing risk predictions and explanations
        """
        if not self.is_loaded:
            if not self.load_models():
                return {'error': 'Models not loaded'}
        
        # Convert form data to features
        cost_features, time_features = self.convert_form_to_features(form_data)
        
        if cost_features is None or time_features is None:
            return {'error': 'Invalid form data'}
        
        try:
            # Predict cost overrun risk
            if self.cost_scaler:
                cost_features_scaled = self.cost_scaler.transform(cost_features)
                cost_prediction = self.cost_model.predict(cost_features_scaled)[0]
                cost_probabilities = self.cost_model.predict_proba(cost_features_scaled)[0]
            else:
                cost_prediction = self.cost_model.predict(cost_features)[0]
                cost_probabilities = self.cost_model.predict_proba(cost_features)[0]
            
            # Predict time delay risk
            if self.time_scaler:
                time_features_scaled = self.time_scaler.transform(time_features)
                time_prediction = self.time_model.predict(time_features_scaled)[0]
                time_probabilities = self.time_model.predict_proba(time_features_scaled)[0]
            else:
                time_prediction = self.time_model.predict(time_features)[0]
                time_probabilities = self.time_model.predict_proba(time_features)[0]
            
            # Get risk level labels
            risk_levels = self.metadata.get('risk_levels', {0: 'Low', 1: 'Medium', 2: 'High'})
            
            # Get feature importance for explanations
            cost_importance = self.metadata.get('feature_importance', {}).get('cost_overrun', {})
            time_importance = self.metadata.get('feature_importance', {}).get('time_delay', {})
            
            # Generate explanations
            cost_explanation = self._generate_explanation(
                cost_features.iloc[0].values, 
                self.metadata.get('cost_features', []),
                cost_importance,
                'cost overrun'
            )
            
            time_explanation = self._generate_explanation(
                time_features.iloc[0].values,
                self.metadata.get('time_features', []),
                time_importance,
                'time delay'
            )
            
            return {
                'success': True,
                'cost_overrun_risk': {
                    'prediction': int(cost_prediction),
                    'risk_level': risk_levels.get(str(int(cost_prediction)), 'Unknown'),
                    'probabilities': {
                        'Low': float(cost_probabilities[0]),
                        'Medium': float(cost_probabilities[1]),
                        'High': float(cost_probabilities[2])
                    },
                    'explanation': cost_explanation
                },
                'time_delay_risk': {
                    'prediction': int(time_prediction),
                    'risk_level': risk_levels.get(str(int(time_prediction)), 'Unknown'),
                    'probabilities': {
                        'Low': float(time_probabilities[0]),
                        'Medium': float(time_probabilities[1]),
                        'High': float(time_probabilities[2])
                    },
                    'explanation': time_explanation
                }
            }
            
        except Exception as e:
            return {'error': f'Prediction failed: {str(e)}'}
    
    def _generate_explanation(self, features, feature_names, importance, risk_type):
        """Generate human-readable explanation for the prediction."""
        try:
            # Get top 3 most important features
            top_features = list(importance.items())[:3]
            
            explanations = []
            for feature_name, importance_score in top_features:
                if feature_name in feature_names:
                    feature_idx = feature_names.index(feature_name)
                    feature_value = features[feature_idx]
                    
                    # Generate contextual explanation
                    explanation = self._get_feature_explanation(
                        feature_name, feature_value, importance_score, risk_type
                    )
                    explanations.append(explanation)
            
            return explanations
            
        except Exception as e:
            return [f"Unable to generate explanation: {str(e)}"]
    
    def _get_feature_explanation(self, feature_name, value, importance, risk_type):
        """Get contextual explanation for a specific feature."""
        explanations = {
            'budget_per_sqft': f"Budget per sq.ft of ₹{value:.0f} significantly influences {risk_type} risk",
            'design_complexity_score': f"Design complexity score of {value:.0f} is a key factor in {risk_type} risk",
            'building_size_sqft': f"Building size of {value:.0f} sq.ft affects {risk_type} probability",
            'customization_level': f"Customization level of {value:.0f} impacts {risk_type} likelihood",
            'num_floors': f"Number of floors ({value:.0f}) contributes to {risk_type} risk",
            'development_constraint_level': f"Site constraints (level {value:.0f}) influence {risk_type} risk",
            'planned_duration_months': f"Planned duration of {value:.0f} months affects {risk_type} probability",
            'site_difficulty_score': f"Site difficulty score of {value:.0f} impacts {risk_type} risk"
        }
        
        return explanations.get(
            feature_name, 
            f"{feature_name.replace('_', ' ').title()} (value: {value:.1f}) influences {risk_type} risk"
        )

# Global predictor instance
_predictor_instance = None

def get_predictor():
    """Get or create the global predictor instance."""
    global _predictor_instance
    if _predictor_instance is None:
        _predictor_instance = ConstructionRiskPredictor()
    return _predictor_instance