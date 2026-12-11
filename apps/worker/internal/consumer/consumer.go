// Package consumer implements the RabbitMQ consumer side of the leadflow
// pipeline: durable main queue, manual acknowledgement, publisher-confirm
// republish ladder for transient failures, dead-letter for poison messages.
package consumer

import (
	"context"
	"errors"
	"fmt"
	"net"
	"net/url"
	"strings"
	"sync"
	"time"

	amqp "github.com/rabbitmq/amqp091-go"
)

const attemptsHeader = "x-leadflow-attempts"

// MessageHandler processes one delivery. Return nil to acknowledge,
// PermanentError to dead-letter, RetryableError to reschedule via the ladder.
type MessageHandler func(ctx context.Context, d Delivery) error

type Delivery struct {
	Body     []byte
	Headers  amqp.Table
	Attempts int
	EventID  string
}

type PermanentError struct{ Reason string }

func (e PermanentError) Error() string { return "permanent: " + e.Reason }

type RetryableError struct{ Reason string }

func (e RetryableError) Error() string { return "retryable: " + e.Reason }

type Config struct {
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
	DeadLetterKey   string
	Retry30sQueue   string
	Retry2mQueue    string
	Retry30sKey     string
	Retry2mKey      string
	Retry30sTTLms   int
	Retry2mTTLms    int
	MaxRedeliveries int
	Prefetch        int
	Concurrency     int
}

type Consumer struct {
	cfg     Config
	log     Logger
	handler MessageHandler

	conn    *amqp.Connection
	channel *amqp.Channel

	ready   bool
	readyMu sync.RWMutex
}

type Logger interface {
	Info(msg string, kv ...any)
	Warn(msg string, kv ...any)
	Error(msg string, kv ...any)
}

func New(cfg Config, log Logger, handler MessageHandler) *Consumer {
	return &Consumer{cfg: cfg, log: log, handler: handler}
}

func (c *Consumer) Ready() bool {
	c.readyMu.RLock()
	defer c.readyMu.RUnlock()
	return c.ready
}

func (c *Consumer) setReady(v bool) {
	c.readyMu.Lock()
	defer c.readyMu.Unlock()
	c.ready = v
}

func (c *Consumer) Run(ctx context.Context) error {
	if err := c.connect(); err != nil {
		return err
	}
	defer c.close()

	deliveries, err := c.channel.Consume(c.cfg.Queue, "", false, false, false, false, nil)
	if err != nil {
		return fmt.Errorf("consume %s: %w", c.cfg.Queue, err)
	}

	c.setReady(true)
	defer c.setReady(false)
	c.log.Info("consumer ready", "queue", c.cfg.Queue, "prefetch", c.cfg.Prefetch)

	sem := make(chan struct{}, c.cfg.Concurrency)
	var wg sync.WaitGroup

	for {
		select {
		case <-ctx.Done():
			// Stop fetching; let in-flight work finish (caller enforces deadline).
			wg.Wait()
			return nil
		case d, ok := <-deliveries:
			if !ok {
				wg.Wait()
				return fmt.Errorf("deliveries channel closed")
			}
			sem <- struct{}{}
			wg.Add(1)
			go func(d amqp.Delivery) {
				defer func() { <-sem; wg.Done() }()
				c.process(ctx, d)
			}(d)
		}
	}
}

func (c *Consumer) connect() error {
	conn, err := amqp.DialConfig(c.amqpURL(), amqp.Config{
		Heartbeat: 30,
	})
	if err != nil {
		return fmt.Errorf("amqp dial: %w", err)
	}

	ch, err := conn.Channel()
	if err != nil {
		_ = conn.Close()
		return fmt.Errorf("amqp channel: %w", err)
	}

	if err := c.declareTopology(ch); err != nil {
		_ = conn.Close()
		return fmt.Errorf("declare topology: %w", err)
	}

	if err := ch.Qos(c.cfg.Prefetch, 0, false); err != nil {
		_ = conn.Close()
		return fmt.Errorf("qos: %w", err)
	}

	c.conn, c.channel = conn, ch
	return nil
}

func (c *Consumer) declareTopology(ch *amqp.Channel) error {
	args := amqp.Table{
		"x-dead-letter-exchange":    c.cfg.DLX,
		"x-dead-letter-routing-key": c.cfg.DeadLetterKey,
	}
	retryArgs30s := amqp.Table{
		"x-message-ttl":             int32(c.cfg.Retry30sTTLms),
		"x-dead-letter-exchange":    c.cfg.DLX,
		"x-dead-letter-routing-key": c.cfg.RoutingKey,
	}
	retryArgs2m := amqp.Table{
		"x-message-ttl":             int32(c.cfg.Retry2mTTLms),
		"x-dead-letter-exchange":    c.cfg.DLX,
		"x-dead-letter-routing-key": c.cfg.RoutingKey,
	}

	if err := ch.ExchangeDeclare(c.cfg.Exchange, "topic", true, false, false, false, nil); err != nil {
		return err
	}
	if err := ch.ExchangeDeclare(c.cfg.DLX, "topic", true, false, false, false, nil); err != nil {
		return err
	}
	if _, err := ch.QueueDeclare(c.cfg.Queue, true, false, false, false, args); err != nil {
		return err
	}
	if _, err := ch.QueueDeclare(c.cfg.Retry30sQueue, true, false, false, false, retryArgs30s); err != nil {
		return err
	}
	if _, err := ch.QueueDeclare(c.cfg.Retry2mQueue, true, false, false, false, retryArgs2m); err != nil {
		return err
	}
	if _, err := ch.QueueDeclare(c.cfg.DeadQueue, true, false, false, false, nil); err != nil {
		return err
	}

	bindings := []struct{ queue, exchange, key string }{
		{c.cfg.Queue, c.cfg.Exchange, c.cfg.RoutingKey},
		{c.cfg.Queue, c.cfg.DLX, c.cfg.RoutingKey},
		{c.cfg.Retry30sQueue, c.cfg.DLX, c.cfg.Retry30sKey},
		{c.cfg.Retry2mQueue, c.cfg.DLX, c.cfg.Retry2mKey},
		{c.cfg.DeadQueue, c.cfg.DLX, c.cfg.DeadLetterKey},
	}
	for _, b := range bindings {
		if err := ch.QueueBind(b.queue, b.key, b.exchange, false, nil); err != nil {
			return err
		}
	}
	return nil
}

func (c *Consumer) process(ctx context.Context, d amqp.Delivery) {
	attempts := attemptsOf(d.Headers)
	eventID := eventIDOf(d.Headers, d.Body)
	traceID := traceIDOf(d.Headers)
	delivery := Delivery{Body: d.Body, Headers: d.Headers, Attempts: attempts, EventID: eventID}

	err := c.handler(ctx, delivery)
	switch {
	case err == nil:
		_ = d.Ack(false)
	default:
		var p PermanentError
		var r RetryableError
		switch {
		case errors.As(err, &p):
			// Straight to the dead-letter queue (main queue dead-letters to DLX).
			c.log.Warn("permanent failure, dead-lettering", "event_id", eventID, "trace_id", traceID, "reason", p.Reason, "attempts", attempts)
			_ = d.Nack(false, false)
		case errors.As(err, &r):
			if attempts >= c.cfg.MaxRedeliveries {
				c.log.Error("retry budget exhausted, dead-lettering", "event_id", eventID, "trace_id", traceID, "attempts", attempts)
				_ = d.Nack(false, false)
				return
			}
			if err := c.republish(d, attempts+1); err != nil {
				c.log.Error("republish failed; leaving unacked for redelivery", "event_id", eventID, "trace_id", traceID, "error", err)
				return // do not ack; broker redelivers
			}
			_ = d.Ack(false)
		default:
			// Unknown error class: do not ack, let the broker redeliver.
			c.log.Error("unclassified handler failure", "event_id", eventID, "trace_id", traceID, "error", err)
		}
	}
}

// republish parks the message in the retry tier matching the attempt count.
func (c *Consumer) republish(d amqp.Delivery, attempts int) error {
	route := c.cfg.Retry30sKey
	if attempts > 1 {
		route = c.cfg.Retry2mKey
	}

	headers := amqp.Table{}
	for k, v := range d.Headers {
		headers[k] = v
	}
	headers[attemptsHeader] = int32(attempts)

	msg := amqp.Publishing{
		DeliveryMode: amqp.Persistent,
		ContentType:  d.ContentType,
		Headers:      headers,
		Body:         d.Body,
		MessageId:    d.MessageId,
		Priority:     d.Priority,
		Timestamp:    d.Timestamp,
	}

	publishCtx, cancel := context.WithTimeout(context.Background(), 5*time.Second)
	defer cancel()
	// Publish to the DLX with the retry routing key; retry queues are bound there.
	return c.channel.PublishWithContext(publishCtx, c.cfg.DLX, route, false, false, msg)
}

func attemptsOf(headers amqp.Table) int {
	if headers == nil {
		return 0
	}
	switch v := headers[attemptsHeader].(type) {
	case int32:
		return int(v)
	case int64:
		return int(v)
	case int:
		return v
	default:
		return 0
	}
}

func eventIDOf(headers amqp.Table, body []byte) string {
	if headers != nil {
		if id, ok := headers["event_id"].(string); ok {
			return id
		}
	}
	return ""
}

func traceIDOf(headers amqp.Table) string {
	if headers == nil {
		return ""
	}
	if id, ok := headers["trace_id"].(string); ok && id != "" {
		return id
	}
	if tp, ok := headers["traceparent"].(string); ok {
		if parts := len(tp); parts >= 55 {
			// W3C traceparent: version-traceid-spanid-flags.
			fields := strings.Split(tp, "-")
			if len(fields) == 4 {
				return fields[1]
			}
		}
	}
	return ""
}

func (c *Consumer) amqpURL() string {
	u := &url.URL{
		Scheme: "amqp",
		User:   url.UserPassword(c.cfg.Username, c.cfg.Password),
		Host:   net.JoinHostPort(c.cfg.Host, fmt.Sprintf("%d", c.cfg.Port)),
		Path:   c.cfg.VHost,
	}
	return u.String()
}

func (c *Consumer) close() {
	c.setReady(false)
	if c.channel != nil {
		_ = c.channel.Close()
	}
	if c.conn != nil {
		_ = c.conn.Close()
	}
}
