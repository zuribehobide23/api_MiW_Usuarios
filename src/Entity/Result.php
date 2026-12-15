<?php

namespace App\Entity;

use DateTime;
use Doctrine\ORM\Mapping as ORM;
use Hateoas\Configuration\Annotation as Hateoas;
use JetBrains\PhpStorm\ArrayShape;
use JMS\Serializer\Annotation as Serializer;
use JsonSerializable;

#[ORM\Entity, ORM\Table(name: 'results')]
#[ORM\Index(name: 'IDX_USER_ID', columns: ['user_id'])]
#[Serializer\XmlRoot(name: Result::RESULT_ATTR)]
#[Serializer\XmlNamespace(uri: 'http://www.w3.org/2005/Atom', prefix: 'atom')]
#[Serializer\AccessorOrder(order: 'custom', custom: ['id', 'result', 'user', 'time', '_links'])]
#[Hateoas\Relation(
    name: 'parent',
    href: '/api/v1/results'
)]
#[Hateoas\Relation(
    name: 'self',
    href: "expr('/api/v1/results' ~ '/' ~ object.getId())"
)]
class Result implements JsonSerializable
{
    public final const string RESULT_ATTR = 'result';
    public final const string USER_ATTR = 'user';
    public final const string TIME_ATTR = 'time';

    #[ORM\Column(
        name: 'id',
        type: 'integer',
        nullable: false,
    )]
    #[ORM\Id, ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[Serializer\XmlAttribute]
    protected ?int $id = 0;

    #[ORM\Column(
        name: 'result',
        type: 'integer',
        nullable: false,
    )]
    #[Serializer\SerializedName(Result::RESULT_ATTR), Serializer\XmlElement(cdata: false)]
    protected int $result;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(
        name: 'user_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'CASCADE'
    )]
    #[Serializer\SerializedName(Result::USER_ATTR), Serializer\XmlElement(cdata: false)]
    protected User $user;

    #[ORM\Column(
        name: 'time',
        type: 'datetime',
        nullable: false,
    )]
    #[Serializer\SerializedName(Result::TIME_ATTR), Serializer\XmlElement(cdata: false)]
    #[Serializer\Type("DateTime<'Y-m-d H:i:s'>")]
    protected DateTime $time;

    /**
     * Result constructor.
     *
     * @param int $result
     * @param User|null $user
     * @param DateTime|null $time
     */
    public function __construct(
        int $result = 0,
        ?User $user = null,
        ?DateTime $time = null
    ) {
        $this->result = $result;
        if (null !== $user) {
            $this->user = $user;
        }
        $this->time = $time ?? new DateTime('now');
    }

    /**
     * @return int|null
     */
    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return int
     */
    public function getResult(): int
    {
        return $this->result;
    }

    /**
     * @param int $result
     * @return void
     */
    public function setResult(int $result): void
    {
        $this->result = $result;
    }

    /**
     * @return User
     */
    public function getUser(): User
    {
        return $this->user;
    }

    /**
     * @param User $user
     * @return void
     */
    public function setUser(User $user): void
    {
        $this->user = $user;
    }

    /**
     * @return DateTime
     */
    public function getTime(): DateTime
    {
        return $this->time;
    }

    /**
     * @param DateTime $time
     * @return void
     */
    public function setTime(DateTime $time): void
    {
        $this->time = $time;
    }

    /**
     * @inheritDoc
     *
     * @return array<string, int|string|User|null>
     */
    #[ArrayShape([
        'Id' => 'int|null',
        self::RESULT_ATTR => 'int',
        self::USER_ATTR => User::class,
        self::TIME_ATTR => 'string',
    ])]
    public function jsonSerialize(): array
    {
        return [
            'Id' => $this->getId(),
            self::RESULT_ATTR => $this->getResult(),
            self::USER_ATTR => $this->getUser(),
            self::TIME_ATTR => $this->getTime()->format('Y-m-d H:i:s'),
        ];
    }
}
