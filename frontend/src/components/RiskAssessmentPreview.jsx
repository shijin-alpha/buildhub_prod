import React, { useState, useEffect } from 'react';
import { useToast } from './ToastProvider.jsx';
import '../styles/RiskAssessmentPreview.css';

const RiskAssessmentPreview = ({ 
  formData, 
  onProceed, 
  onRevise, 
  isVisible = false 
}) => {
  const toast = useToast();
  const [riskAssessment, setRiskAssessment] = useState(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(null);
  const [animationStep, setAnimationStep] = useState(0);

  // Perform risk assessment when component becomes visible
  useEffect(() => {
    if (isVisible && formData) {
      setAnimationStep(0);
      performRiskAssessment();
    }
  }, [isVisible, formData]);

  // Animation sequence
  useEffect(() => {
    if (riskAssessment && animationStep < 3) {
      const timer = setTimeout(() => {
        setAnimationStep(prev => prev + 1);
      }, 300);
      return () => clearTimeout(timer);
    }
  }, [riskAssessment, animationStep]);

  const performRiskAssessment = async () => {
    setLoading(true);
    setError(null);
    
    try {
      const response = await fetch('/buildhub/backend/api/ml/predict_construction_risks.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json'
        },
        credentials: 'include',
        body: JSON.stringify(formData)
      });
      
      const result = await response.json();
      
      if (result.success) {
        setRiskAssessment(result.data);
      } else {
        throw new Error(result.error || 'Risk assessment failed');
      }
    } catch (err) {
      console.error('Risk assessment error:', err);
      setError(err.message);
      toast.error('Failed to perform risk assessment: ' + err.message);
    } finally {
      setLoading(false);
    }
  };

  const getRiskColor = (riskLevel) => {
    switch (riskLevel?.toLowerCase()) {
      case 'low': return '#10b981';
      case 'medium': return '#f59e0b';
      case 'high': return '#ef4444';
      default: return '#6b7280';
    }
  };

  const getRiskIcon = (riskLevel) => {
    switch (riskLevel?.toLowerCase()) {
      case 'low': return '🟢';
      case 'medium': return '🟡';
      case 'high': return '🔴';
      default: return '⚪';
    }
  };

  // Convert technical explanations to simple language
  const simplifyExplanation = (explanation) => {
    if (!explanation) return '';
    
    // Replace technical terms with simple language
    return explanation
      .replace(/Design complexity score of (\d+)/i, 'Your design has $1 special features')
      .replace(/Budget per sq\.ft of ₹(\d+)/i, 'Your budget of ₹$1 per square foot')
      .replace(/is a key factor in cost overrun risk/i, 'may increase costs')
      .replace(/significantly influences cost overrun risk/i, 'could lead to higher expenses')
      .replace(/influences cost overrun risk/i, 'affects your budget')
      .replace(/Budget Amount \(value: ([\d.]+)\)/i, 'Your total budget of ₹$1')
      .replace(/contributes to time delay risk/i, 'may take more time to build')
      .replace(/impacts time delay risk/i, 'could delay completion')
      .replace(/affects time delay probability/i, 'influences project timeline')
      .replace(/Site difficulty score of (\d+)/i, 'Your site has some challenges (level $1)')
      .replace(/Planned duration of (\d+) months/i, '$1 months construction time');
  };

  // Get user-friendly risk message
  const getRiskMessage = (riskLevel, type) => {
    const messages = {
      cost: {
        low: "Great news! Your project budget looks realistic and achievable.",
        medium: "Your budget is reasonable, but keep some extra funds ready for unexpected costs.",
        high: "Important: Your project may cost more than planned. Consider increasing your budget by 15-20%."
      },
      time: {
        low: "Excellent! Your project should complete on time as planned.",
        medium: "Your timeline is achievable, but expect minor delays of 1-2 months.",
        high: "Note: Construction may take longer than expected. Plan for 3-6 months extra time."
      }
    };
    
    return messages[type]?.[riskLevel?.toLowerCase()] || '';
  };

  // Check if project is too risky to proceed (both cost and time are high)
  const isProjectTooRisky = () => {
    if (!riskAssessment) return false;
    
    const costRisk = riskAssessment.cost_overrun_risk?.risk_level?.toLowerCase();
    const timeRisk = riskAssessment.time_delay_risk?.risk_level?.toLowerCase();
    
    // Block submission if BOTH risks are high
    return costRisk === 'high' && timeRisk === 'high';
  };

  // Get blocking message
  const getBlockingMessage = () => {
    return {
      title: "⚠️ Project Cannot Be Submitted",
      message: "Based on our AI analysis, this project has extremely high risks in both budget and timeline. This suggests the project requirements may be unrealistic or need significant revision.",
      suggestions: [
        "Reduce the design complexity or special features",
        "Increase your budget to match the project scope",
        "Extend the planned construction timeline",
        "Simplify the architectural requirements",
        "Consider building in phases instead of all at once"
      ]
    };
  };

  if (!isVisible) return null;

  return (
    <div style={{
      position: 'fixed',
      top: 0,
      left: 0,
      right: 0,
      bottom: 0,
      backgroundColor: 'rgba(0, 0, 0, 0.5)',
      display: 'flex',
      alignItems: 'center',
      justifyContent: 'center',
      zIndex: 1000,
      padding: '20px'
    }}>
      <div style={{
        backgroundColor: 'white',
        borderRadius: '12px',
        padding: '24px',
        maxWidth: '800px',
        width: '100%',
        maxHeight: '90vh',
        overflowY: 'auto',
        boxShadow: '0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04)'
      }}>
        {/* Header */}
        <div style={{
          textAlign: 'center',
          marginBottom: '24px',
          borderBottom: '2px solid #e5e7eb',
          paddingBottom: '16px'
        }}>
          <h2 style={{
            fontSize: '24px',
            fontWeight: 'bold',
            color: '#1f2937',
            margin: '0 0 8px 0'
          }}>
            🎯 Your Project Risk Report
          </h2>
          <p style={{
            color: '#6b7280',
            fontSize: '14px',
            margin: 0
          }}>
            Simple insights about your construction project
          </p>
        </div>

        {loading && (
          <div style={{
            textAlign: 'center',
            padding: '40px',
            color: '#6b7280'
          }}>
            <div style={{ fontSize: '48px', marginBottom: '16px' }}>🔄</div>
            <p>Analyzing your project...</p>
          </div>
        )}

        {error && (
          <div style={{
            backgroundColor: '#fef2f2',
            border: '1px solid #fecaca',
            borderRadius: '8px',
            padding: '16px',
            marginBottom: '24px'
          }}>
            <div style={{ color: '#dc2626', fontWeight: '600', marginBottom: '8px' }}>
              ❌ Unable to analyze risks
            </div>
            <p style={{ color: '#7f1d1d', margin: 0 }}>{error}</p>
          </div>
        )}

        {riskAssessment && (
          <div>
            {/* Risk Overview Cards */}
            <div style={{
              display: 'grid',
              gridTemplateColumns: '1fr 1fr',
              gap: '16px',
              marginBottom: '24px'
            }}>
              {/* Cost Risk */}
              <div style={{
                border: `2px solid ${getRiskColor(riskAssessment.cost_overrun_risk?.risk_level)}`,
                borderRadius: '12px',
                padding: '20px',
                backgroundColor: '#fafafa'
              }}>
                <div style={{
                  display: 'flex',
                  alignItems: 'center',
                  marginBottom: '12px'
                }}>
                  <span style={{ fontSize: '24px', marginRight: '8px' }}>💰</span>
                  <h3 style={{
                    fontSize: '18px',
                    fontWeight: '600',
                    color: '#1f2937',
                    margin: 0
                  }}>
                    Budget Risk
                  </h3>
                </div>
                
                <div style={{
                  display: 'flex',
                  alignItems: 'center',
                  marginBottom: '16px'
                }}>
                  <span style={{ fontSize: '20px', marginRight: '8px' }}>
                    {getRiskIcon(riskAssessment.cost_overrun_risk?.risk_level)}
                  </span>
                  <span style={{
                    fontSize: '24px',
                    fontWeight: 'bold',
                    color: getRiskColor(riskAssessment.cost_overrun_risk?.risk_level)
                  }}>
                    {riskAssessment.cost_overrun_risk?.risk_level}
                  </span>
                </div>

                <div style={{ 
                  fontSize: '14px', 
                  color: '#374151',
                  backgroundColor: '#fff',
                  padding: '12px',
                  borderRadius: '8px',
                  marginBottom: '12px',
                  lineHeight: '1.5'
                }}>
                  {getRiskMessage(riskAssessment.cost_overrun_risk?.risk_level, 'cost')}
                </div>

                <div style={{ fontSize: '13px', color: '#6b7280' }}>
                  <strong>Why this matters:</strong>
                  <ul style={{ margin: '8px 0 0 0', paddingLeft: '20px' }}>
                    {riskAssessment.cost_overrun_risk?.explanation?.slice(0, 2).map((factor, idx) => (
                      <li key={idx} style={{ marginBottom: '6px', lineHeight: '1.4' }}>
                        {simplifyExplanation(factor)}
                      </li>
                    ))}
                  </ul>
                </div>
              </div>

              {/* Time Risk */}
              <div style={{
                border: `2px solid ${getRiskColor(riskAssessment.time_delay_risk?.risk_level)}`,
                borderRadius: '12px',
                padding: '20px',
                backgroundColor: '#fafafa'
              }}>
                <div style={{
                  display: 'flex',
                  alignItems: 'center',
                  marginBottom: '12px'
                }}>
                  <span style={{ fontSize: '24px', marginRight: '8px' }}>⏰</span>
                  <h3 style={{
                    fontSize: '18px',
                    fontWeight: '600',
                    color: '#1f2937',
                    margin: 0
                  }}>
                    Timeline Risk
                  </h3>
                </div>
                
                <div style={{
                  display: 'flex',
                  alignItems: 'center',
                  marginBottom: '16px'
                }}>
                  <span style={{ fontSize: '20px', marginRight: '8px' }}>
                    {getRiskIcon(riskAssessment.time_delay_risk?.risk_level)}
                  </span>
                  <span style={{
                    fontSize: '24px',
                    fontWeight: 'bold',
                    color: getRiskColor(riskAssessment.time_delay_risk?.risk_level)
                  }}>
                    {riskAssessment.time_delay_risk?.risk_level}
                  </span>
                </div>

                <div style={{ 
                  fontSize: '14px', 
                  color: '#374151',
                  backgroundColor: '#fff',
                  padding: '12px',
                  borderRadius: '8px',
                  marginBottom: '12px',
                  lineHeight: '1.5'
                }}>
                  {getRiskMessage(riskAssessment.time_delay_risk?.risk_level, 'time')}
                </div>

                <div style={{ fontSize: '13px', color: '#6b7280' }}>
                  <strong>Why this matters:</strong>
                  <ul style={{ margin: '8px 0 0 0', paddingLeft: '20px' }}>
                    {riskAssessment.time_delay_risk?.explanation?.slice(0, 2).map((factor, idx) => (
                      <li key={idx} style={{ marginBottom: '6px', lineHeight: '1.4' }}>
                        {simplifyExplanation(factor)}
                      </li>
                    ))}
                  </ul>
                </div>
              </div>
            </div>

            {/* Blocking Warning for High Risk Projects */}
            {isProjectTooRisky() && (
              <div style={{
                backgroundColor: '#fef2f2',
                border: '3px solid #ef4444',
                borderRadius: '12px',
                padding: '24px',
                marginBottom: '24px'
              }}>
                <h4 style={{
                  fontSize: '18px',
                  fontWeight: '700',
                  color: '#dc2626',
                  marginBottom: '16px',
                  display: 'flex',
                  alignItems: 'center'
                }}>
                  <span style={{ fontSize: '24px', marginRight: '8px' }}>🚫</span>
                  {getBlockingMessage().title}
                </h4>
                
                <div style={{ fontSize: '14px', color: '#7f1d1d', lineHeight: '1.6', marginBottom: '16px' }}>
                  <p style={{ margin: '0 0 16px 0', fontWeight: '600' }}>
                    {getBlockingMessage().message}
                  </p>
                  
                  <p style={{ margin: '0 0 12px 0', fontWeight: '600' }}>
                    Please revise your project by:
                  </p>
                  <ul style={{ margin: '0', paddingLeft: '24px' }}>
                    {getBlockingMessage().suggestions.map((suggestion, idx) => (
                      <li key={idx} style={{ marginBottom: '8px' }}>
                        {suggestion}
                      </li>
                    ))}
                  </ul>
                </div>

                <div style={{
                  backgroundColor: '#fee2e2',
                  borderRadius: '8px',
                  padding: '12px',
                  fontSize: '13px',
                  color: '#991b1b',
                  fontWeight: '600',
                  textAlign: 'center'
                }}>
                  ⚠️ You must revise your project details before submission
                </div>
              </div>
            )}

            {/* What This Means Section - Only show if not blocking */}
            {!isProjectTooRisky() && (
              <div style={{
                backgroundColor: '#f0f9ff',
                border: '2px solid #bae6fd',
                borderRadius: '12px',
                padding: '20px',
                marginBottom: '24px'
              }}>
                <h4 style={{
                  fontSize: '16px',
                  fontWeight: '600',
                  color: '#1f2937',
                  marginBottom: '12px',
                  display: 'flex',
                  alignItems: 'center'
                }}>
                  <span style={{ fontSize: '20px', marginRight: '8px' }}>💡</span>
                  What should you do?
                </h4>
                
                <div style={{ fontSize: '14px', color: '#374151', lineHeight: '1.6' }}>
                  {riskAssessment.cost_overrun_risk?.risk_level?.toLowerCase() === 'high' && (
                    <p style={{ margin: '0 0 12px 0' }}>
                      <strong>Budget:</strong> Add 15-20% extra to your budget as a safety cushion. This will help you handle unexpected costs without stress.
                    </p>
                  )}
                  {riskAssessment.cost_overrun_risk?.risk_level?.toLowerCase() === 'medium' && (
                    <p style={{ margin: '0 0 12px 0' }}>
                      <strong>Budget:</strong> Keep 10-15% extra funds ready for minor unexpected expenses.
                    </p>
                  )}
                  {riskAssessment.time_delay_risk?.risk_level?.toLowerCase() === 'high' && (
                    <p style={{ margin: '0 0 12px 0' }}>
                      <strong>Timeline:</strong> Plan for 3-6 months extra time. Don't schedule important events (like moving in) too close to the expected completion date.
                    </p>
                  )}
                  {riskAssessment.time_delay_risk?.risk_level?.toLowerCase() === 'medium' && (
                    <p style={{ margin: '0 0 12px 0' }}>
                      <strong>Timeline:</strong> Expect 1-2 months delay. Build some buffer time into your plans.
                    </p>
                  )}
                  <p style={{ margin: 0 }}>
                    <strong>Remember:</strong> These are predictions based on similar projects. Your actual experience may vary. Regular communication with your architect and contractor will help keep things on track.
                  </p>
                </div>
              </div>
            )}

            {/* AI Info - Simplified */}
            <div style={{
              backgroundColor: '#f9fafb',
              border: '1px solid #e5e7eb',
              borderRadius: '8px',
              padding: '12px',
              marginBottom: '24px',
              fontSize: '12px',
              color: '#6b7280',
              textAlign: 'center'
            }}>
              <span style={{ marginRight: '4px' }}>🤖</span>
              This analysis is based on data from 1000+ similar construction projects
            </div>
          </div>
        )}

        {/* Action Buttons */}
        <div style={{
          display: 'flex',
          justifyContent: 'space-between',
          gap: '12px',
          marginTop: '24px'
        }}>
          <button
            onClick={onRevise}
            style={{
              flex: 1,
              padding: '14px 24px',
              backgroundColor: isProjectTooRisky() ? '#ef4444' : '#f3f4f6',
              color: isProjectTooRisky() ? 'white' : '#374151',
              border: isProjectTooRisky() ? 'none' : '1px solid #d1d5db',
              borderRadius: '8px',
              fontSize: '15px',
              fontWeight: '600',
              cursor: 'pointer',
              transition: 'all 0.2s'
            }}
            onMouseOver={(e) => {
              e.target.style.backgroundColor = isProjectTooRisky() ? '#dc2626' : '#e5e7eb';
            }}
            onMouseOut={(e) => {
              e.target.style.backgroundColor = isProjectTooRisky() ? '#ef4444' : '#f3f4f6';
            }}
          >
            {isProjectTooRisky() ? '⚠️ Revise Project Details (Required)' : '← Change Project Details'}
          </button>
          
          {!isProjectTooRisky() && (
            <button
              onClick={onProceed}
              disabled={loading || error}
              style={{
                flex: 1,
                padding: '14px 24px',
                backgroundColor: loading || error ? '#9ca3af' : '#3b82f6',
                color: 'white',
                border: 'none',
                borderRadius: '8px',
                fontSize: '15px',
                fontWeight: '600',
                cursor: loading || error ? 'not-allowed' : 'pointer',
                transition: 'all 0.2s'
              }}
              onMouseOver={(e) => {
                if (!loading && !error) {
                  e.target.style.backgroundColor = '#2563eb';
                }
              }}
              onMouseOut={(e) => {
                if (!loading && !error) {
                  e.target.style.backgroundColor = '#3b82f6';
                }
              }}
            >
              Continue with My Request →
            </button>
          )}
        </div>
      </div>
    </div>
  );
};

export default RiskAssessmentPreview;
