// Package config loads worker configuration from the environment and secret files.
// No secrets are read from command-line flags or logged.
package config

import (
	"fmt"
	"os"
	"strconv"
	"strings"
	"time"
)

type Config struct {
	RabbitMQ          RabbitMQ
	Laravel           Laravel
	Worker            Worker
	Health            Health
	OpenRouter        OpenRouter
	DecisionProvider  string
	Thresholds        Thresholds
	Retrieval         Retrieval
	InternalServiceID string
	LogLevel          string
}

// Retrieval configures FAQ search against the control plane
// (STORY-020). Only "full_text" is implemented until STORY-021/022.
type Retrieval struct {
	Mode  string
	Limit int
}

type Thresholds struct {
	// IntentConfidence is the minimum FAQ_QUERY probability required to take
	// the automatic-reply path (>=). Calibrate from the labelled dataset.
	IntentConfidence float64
	// RequiresHuman is the probability at or above which a person takes over (>=).
	RequiresHuman float64
}

type OpenRouter struct {
	BaseURL           string
	APIKey            string
	DecisionsModel    string
	DecisionsTimeout  time.Duration
	ChatModel         string
	GenerationTimeout time.Duration
	MaxRetries        int
	BreakerThreshold  int
	BreakerCooldown   time.Duration
}

type RabbitMQ struct {
	Host            string
	Port            int
	Username        string
	Password        string
	VHost           string
	Exchange        string
	Queue           string
	RoutingKey      string
	DLX             string
	DeadQueue       string
	Retry30sQueue   string
	Retry2mQueue    string
	Retry30sTTLms   int
	Retry2mTTLms    int
	DeadLetterKey   string
	Retry30sKey     string
	Retry2mKey      string
	MaxRedeliveries int
}

type Laravel struct {
	BaseURL      string
	ServiceToken string
	Timeout      time.Duration
}

type Worker struct {
	Prefetch        int
	Concurrency     int
	InflightWait    time.Duration
	ProviderTimeout time.Duration
}

type Health struct {
	Addr string
}

func Load() (Config, error) {
	rmqPassword, err := readSecret("", os.Getenv("RABBITMQ_PASSWORD_FILE"))
	if err != nil {
		return Config{}, fmt.Errorf("rabbitmq password: %w", err)
	}
	rmqPassword = firstNonEmpty(os.Getenv("RABBITMQ_CONSUMER_PASSWORD"), rmqPassword)
	if rmqPassword == "" {
		return Config{}, fmt.Errorf("rabbitmq password: set RABBITMQ_CONSUMER_PASSWORD or RABBITMQ_PASSWORD_FILE")
	}

	serviceToken, err := readSecret(os.Getenv("INTERNAL_SERVICE_TOKEN"), os.Getenv("INTERNAL_SERVICE_TOKEN_FILE"))
	if err != nil {
		return Config{}, fmt.Errorf("internal service token: %w", err)
	}
	if serviceToken == "" {
		return Config{}, fmt.Errorf("internal service token: set INTERNAL_SERVICE_TOKEN or INTERNAL_SERVICE_TOKEN_FILE")
	}

	openRouterKey, err := readSecret(os.Getenv("OPENROUTER_API_KEY"), os.Getenv("OPENROUTER_API_KEY_FILE"))
	if err != nil {
		return Config{}, fmt.Errorf("openrouter api key: %w", err)
	}
	decisionProvider := strings.ToLower(getenv("DECISION_PROVIDER", "deterministic"))
	if decisionProvider != "deterministic" && decisionProvider != "openrouter" && decisionProvider != "fake_failure" {
		return Config{}, fmt.Errorf("DECISION_PROVIDER must be deterministic|openrouter|fake_failure, got %q", decisionProvider)
	}

	retrievalMode := strings.ToLower(getenv("FAQ_RETRIEVAL_MODE", "full_text"))
	if retrievalMode != "full_text" {
		// vector/hybrid land with STORY-021/022; the control plane rejects
		// them today, so refuse to start with an unsupported mode.
		return Config{}, fmt.Errorf("FAQ_RETRIEVAL_MODE must be full_text until STORY-021/022, got %q", retrievalMode)
	}
	retrievalLimit := getenvInt("FAQ_SEARCH_LIMIT", 5)
	if retrievalLimit < 1 || retrievalLimit > 10 {
		return Config{}, fmt.Errorf("FAQ_SEARCH_LIMIT must be 1-10, got %d", retrievalLimit)
	}
	if decisionProvider == "openrouter" && openRouterKey == "" {
		return Config{}, fmt.Errorf("DECISION_PROVIDER=openrouter requires OPENROUTER_API_KEY or OPENROUTER_API_KEY_FILE")
	}

	laravelURL := os.Getenv("LARAVEL_INTERNAL_BASE_URL")
	if laravelURL == "" {
		return Config{}, fmt.Errorf("LARAVEL_INTERNAL_BASE_URL is required")
	}

	return Config{
		RabbitMQ: RabbitMQ{
			Host:            getenv("RABBITMQ_HOST", "127.0.0.1"),
			Port:            getenvInt("RABBITMQ_PORT", 5672),
			Username:        getenv("RABBITMQ_CONSUMER", getenv("RABBITMQ_USERNAME", "lead_agent_consumer")),
			Password:        rmqPassword,
			VHost:           getenv("RABBITMQ_VHOST", "/"),
			Exchange:        getenv("RABBITMQ_EXCHANGE", "leadflow.events"),
			Queue:           getenv("RABBITMQ_QUEUE", "lead.inbound"),
			RoutingKey:      getenv("RABBITMQ_ROUTING_KEY", "lead.inbound"),
			DLX:             getenv("RABBITMQ_DLX", "leadflow.dlx"),
			DeadQueue:       getenv("RABBITMQ_DEAD_QUEUE", "lead.dead"),
			Retry30sQueue:   getenv("RABBITMQ_RETRY_30S_QUEUE", "lead.retry.30s"),
			Retry2mQueue:    getenv("RABBITMQ_RETRY_2M_QUEUE", "lead.retry.2m"),
			Retry30sTTLms:   30_000,
			Retry2mTTLms:    120_000,
			DeadLetterKey:   "lead.dead",
			Retry30sKey:     "retry.30s",
			Retry2mKey:      "retry.2m",
			MaxRedeliveries: 2,
		},
		Laravel: Laravel{
			BaseURL:      laravelURL,
			ServiceToken: serviceToken,
			Timeout:      getenvDuration("LARAVEL_INTERNAL_TIMEOUT", 10*time.Second),
		},
		Worker: Worker{
			Prefetch:        getenvInt("WORKER_PREFETCH", 4),
			Concurrency:     getenvInt("WORKER_CONCURRENCY", 4),
			InflightWait:    getenvDuration("WORKER_INFLIGHT_WAIT", 25*time.Second),
			ProviderTimeout: getenvDuration("AI_DECISION_TIMEOUT", 5*time.Second),
		},
		Health: Health{
			Addr: getenv("HEALTH_ADDR", ":9100"),
		},
		OpenRouter: OpenRouter{
			BaseURL:           getenv("OPENROUTER_BASE_URL", "https://openrouter.ai"),
			APIKey:            openRouterKey,
			DecisionsModel:    getenv("OPENROUTER_DECISIONS_MODEL", "typesafe/jev-1.14"),
			DecisionsTimeout:  getenvDuration("AI_DECISION_TIMEOUT", 5*time.Second),
			ChatModel:         getenv("OPENROUTER_CHAT_MODEL", ""),
			GenerationTimeout: getenvDuration("AI_GENERATION_TIMEOUT", 12*time.Second),
			MaxRetries:        getenvInt("AI_MAX_RETRIES", 2),
			BreakerThreshold:  getenvInt("AI_CIRCUIT_BREAKER_THRESHOLD", 5),
			BreakerCooldown:   time.Duration(getenvInt("AI_CIRCUIT_BREAKER_COOLDOWN_SECONDS", 30)) * time.Second,
		},
		DecisionProvider: decisionProvider,
		Thresholds: Thresholds{
			IntentConfidence: getenvFloat("AI_DECISION_CONFIDENCE_THRESHOLD", 0.5),
			RequiresHuman:    getenvFloat("AI_HUMAN_CONFIDENCE_THRESHOLD", 0.5),
		},
		Retrieval: Retrieval{
			Mode:  retrievalMode,
			Limit: retrievalLimit,
		},
		InternalServiceID: getenv("INTERNAL_SERVICE_ID", "leadflow-worker"),
		LogLevel:          getenv("LOG_LEVEL", "info"),
	}, nil
}

func readSecret(direct, file string) (string, error) {
	if direct != "" {
		return direct, nil
	}
	if file == "" {
		return "", nil
	}
	data, err := os.ReadFile(file)
	if err != nil {
		return "", err
	}
	return strings.TrimSpace(string(data)), nil
}

func getenvFloat(key string, fallback float64) float64 {
	if v := os.Getenv(key); v != "" {
		f, err := strconv.ParseFloat(v, 64)
		if err == nil {
			return f
		}
	}
	return fallback
}

func getenv(key, fallback string) string {
	if v := os.Getenv(key); v != "" {
		return v
	}
	return fallback
}

func getenvInt(key string, fallback int) int {
	if v := os.Getenv(key); v != "" {
		if n, err := strconv.Atoi(v); err == nil {
			return n
		}
	}
	return fallback
}

func getenvDuration(key string, fallback time.Duration) time.Duration {
	if v := os.Getenv(key); v != "" {
		if d, err := time.ParseDuration(v); err == nil {
			return d
		}
	}
	return fallback
}

func firstNonEmpty(values ...string) string {
	for _, v := range values {
		if v != "" {
			return v
		}
	}
	return ""
}
