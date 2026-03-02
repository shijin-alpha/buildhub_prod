"""
ML-Driven Decision Support Framework Training Script

This script trains the risk prediction models for cost overrun and time delay risks
in residential construction projects.
"""

from risk_prediction_pipeline import RiskPredictionPipeline
from risk_predictor import get_predictor

def test_predictions():
    """Test the trained models with sample data."""
    print("\n🧪 Testing Trained Models...")
    
    # Sample form data for testing
    test_form_data = {
        'plot_size_sqft': 2500,
        'building_size_sqft': 2000,
        'num_floors': 2,
        'budget_amount': 2500000,  # 25 lakhs
        'num_bedrooms': 3,
        'num_bathrooms': 2,
        'plot_shape': 'rectangular',
        'topography': 'flat',
        'design_style': 'modern',
        'special_features': 'Swimming pool, Garden',
        'custom_requirements': 'Smart home automation',
        'basement': False,
        'terrace': True,
        'parking': True
    }
    
    # Get predictor and make predictions
    predictor = get_predictor()
    
    # Debug: Check feature conversion
    cost_features, time_features = predictor.convert_form_to_features(test_form_data)
    print(f"🔍 Debug - Cost features shape: {cost_features.shape if cost_features is not None else 'None'}")
    print(f"🔍 Debug - Time features shape: {time_features.shape if time_features is not None else 'None'}")
    
    if predictor.metadata:
        print(f"🔍 Debug - Expected cost features: {len(predictor.metadata.get('cost_features', []))}")
        print(f"🔍 Debug - Expected time features: {len(predictor.metadata.get('time_features', []))}")
    
    result = predictor.predict_risks(test_form_data)
    
    if result.get('success'):
        print("\n✅ Sample Prediction Results:")
        print(f"📊 Cost Overrun Risk: {result['cost_overrun_risk']['risk_level']} "
              f"({result['cost_overrun_risk']['probabilities']['High']:.1%} high risk probability)")
        print(f"⏰ Time Delay Risk: {result['time_delay_risk']['risk_level']} "
              f"({result['time_delay_risk']['probabilities']['High']:.1%} high risk probability)")
        
        print("\n🔍 Key Risk Factors (Cost Overrun):")
        for explanation in result['cost_overrun_risk']['explanation'][:3]:
            print(f"  • {explanation}")
        
        print("\n🔍 Key Risk Factors (Time Delay):")
        for explanation in result['time_delay_risk']['explanation'][:3]:
            print(f"  • {explanation}")
    else:
        print(f"❌ Prediction failed: {result.get('error')}")

if __name__ == "__main__":
    print("🚀 Starting ML-Driven Decision Support Framework Training...")
    
    # Initialize and run the training pipeline
    pipeline = RiskPredictionPipeline()
    success = pipeline.run_complete_pipeline()
    
    if success:
        print("\n✅ Training completed successfully!")
        
        # Test the trained models
        test_predictions()
        
        print("\n🎯 Next Steps:")
        print("  1. Models are saved in backend/ml/models/")
        print("  2. API endpoint available at: backend/api/ml/predict_construction_risks.php")
        print("  3. Ready for integration with Homeowner Custom Request flow")
        
    else:
        print("\n❌ Training failed!")
        print("  Please check the error messages above and ensure:")
        print("  1. Datasets are present in backend/ml/data/")
        print("  2. All required Python packages are installed")
        print("  3. Write permissions exist for backend/ml/models/")

