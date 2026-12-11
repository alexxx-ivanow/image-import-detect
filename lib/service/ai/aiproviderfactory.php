<?php
namespace Abcwww\Imageimport\Service\Ai;

use Abcwww\Imageimport\Service\Ai\Http\ClientInterface;

/**
 * Фабрика AI-провайдеров: создаёт стратегию по коду из настроек модуля.
 * Сторонний код может добавить своего провайдера через registerProvider().
 */
final class AiProviderFactory
{
	public const GIGACHAT = 'gigachat';
	public const OPENAI = 'openai';
	public const ANTHROPIC = 'anthropic';

	/** @var array<string, class-string<AiProviderInterface>> */
	private const BUILT_IN = [
		self::GIGACHAT => GigaChatProvider::class,
		self::OPENAI => OpenAiCompatibleProvider::class,
		self::ANTHROPIC => AnthropicProvider::class,
	];

	/** @var array<string, class-string<AiProviderInterface>> */
	private static array $custom = [];

	/** @param class-string<AiProviderInterface> $className */
	public static function registerProvider(string $code, string $className): void
	{
		if (!is_subclass_of($className, AiProviderInterface::class)) {
			throw new \InvalidArgumentException($className . ' должен реализовывать AiProviderInterface');
		}
		self::$custom[$code] = $className;
	}

	public static function isKnown(string $code): bool
	{
		return isset(self::BUILT_IN[$code]) || isset(self::$custom[$code]);
	}

	/** @return array<string, string> код => название */
	public static function getProviderTitles(): array
	{
		$titles = [];
		foreach (self::BUILT_IN + self::$custom as $code => $className) {
			$titles[$code] = $className::TITLE;
		}
		return $titles;
	}

	/** @throws AiConfigurationException неизвестный код провайдера */
	public static function create(string $code, AiProviderConfig $config, ClientInterface $client): AiProviderInterface
	{
		$className = self::$custom[$code] ?? self::BUILT_IN[$code] ?? null;
		if ($className === null) {
			throw new AiConfigurationException('Неизвестный AI-провайдер: ' . $code);
		}
		return new $className($config, $client);
	}
}
