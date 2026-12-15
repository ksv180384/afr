<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class NewYearWishes
{
    private const ORIGINAL_COUNT = 16;

    // Keep this list append-only. The index is part of each wish's permanent ID.
    private const DEFAULTS = [
        ['Bonne année et bonne santé !', 'С Новым годом! Крепкого вам здоровья!'],
        ['Meilleurs vœux pour la nouvelle année !', 'Всего вам самого доброго в новом году!'],
        ['Bonne année à vous et à vos proches !', 'С Новым годом вас и ваших близких!'],
        ['Que tous vos rêves se réalisent cette année !', 'Пусть в этом году сбудутся все ваши мечты!'],
        ['Je vous souhaite une année pleine de belles rencontres !', 'Желаю вам в новом году встретить много замечательных людей!'],
        ['Que la nouvelle année vous apporte de bonnes nouvelles !', 'Пусть новый год принесёт вам добрые вести!'],
        ['Je vous souhaite douze mois de petits bonheurs !', 'Желаю вам двенадцать месяцев маленьких радостей!'],
        ['Que votre maison soit pleine de rires toute l’année !', 'Пусть весь год в вашем доме звучит смех!'],
        ['Que cette année vous offre un voyage à Paris !', 'Пусть этот год подарит вам поездку в Париж!'],
        ['Que cette année vous réserve de belles surprises !', 'Пусть в этом году вас ждут приятные сюрпризы!'],
        ['Je vous souhaite une année pleine de voyages !', 'Желаю вам в новом году много путешествий!'],
        ['Que chaque jour de cette année vous donne le sourire !', 'Пусть каждый день этого года дарит вам улыбку!'],
        ['Bonne année ! Osez parler français, même avec des erreurs !', 'С Новым годом! Смелее говорите по-французски, даже с ошибками!'],
        ['Je vous souhaite plein de succès en français cette année !', 'Желаю вам больших успехов во французском в этом году!'],
        ['Je vous souhaite plus de temps avec vos proches cette année !', 'Желаю вам в этом году чаще бывать с близкими!'],
        ['À nos projets, à nos rêves et à la nouvelle année !', 'За наши планы, за наши мечты и за Новый год!'],

        ['À minuit, faites un vœu ! Qu’il se réalise cette année !', 'В полночь загадайте желание! Пусть в этом году оно сбудется!'],
        ['Que le premier matin de janvier vous porte chance !', 'Пусть первое январское утро принесёт вам удачу!'],
        ['Bonne année ! Que vos bonnes résolutions durent jusqu’en décembre !', 'С Новым годом! Пусть решимости выполнить новогодние обещания хватит до декабря!'],
        ['Du bonheur en janvier et encore plus en décembre !', 'Счастья вам в январе и ещё больше в декабре!'],
        ['Je vous souhaite de passer le réveillon avec ceux que vous aimez !', 'Желаю вам встретить Новый год с теми, кого вы любите!'],
        ['Que la magie des fêtes vous accompagne toute l’année !', 'Пусть праздничное волшебство будет с вами весь год!'],
        ['À une année aussi pétillante que le champagne !', 'За новый год, такой же искристый, как шампанское!'],
        ['Que cette nuit du Nouvel An soit le début d’une belle histoire !', 'Пусть эта новогодняя ночь станет началом прекрасной истории!'],

        ['Bonne année ! Qu’il y ait toujours une place à votre table pour un ami !', 'С Новым годом! Пусть за вашим столом всегда найдётся место для друга!'],
        ['Que cette année vous rapproche de ceux qui habitent loin !', 'Пусть в этом году станут ближе те, кто живёт далеко!'],
        ['Cette année, disons-nous moins souvent « à bientôt » et voyons-nous plus souvent !', 'Давайте в этом году реже говорить друг другу «до скорого» и чаще встречаться!'],
        ['Je vous souhaite une année riche en nouvelles amitiés !', 'Желаю вам в новом году обрести много новых друзей!'],
        ['Bonne année ! Je vous souhaite de longs déjeuners du dimanche en famille !', 'С Новым годом! Желаю вам долгих воскресных обедов в кругу семьи!'],
        ['Que l’année commence par un appel de quelqu’un qui vous manque !', 'Пусть год начнётся со звонка от того, по кому вы скучаете!'],
        ['À une nouvelle année de fous rires entre amis !', 'За то, чтобы в новом году мы с друзьями почаще смеялись до слёз!'],
        ['Que l’amour frappe à votre porte cette année !', 'Пусть в этом году в вашу дверь постучится любовь!'],

        ['Que cette année vous donne le courage de faire le premier pas !', 'Пусть в этом году вам хватит смелости сделать первый шаг!'],
        ['Bonne année ! C’est le moment de vous lancer dans ce projet qui vous tient à cœur !', 'С Новым годом! Самое время взяться за дело, которое вам так дорого!'],
        ['Je vous souhaite de trouver votre voie cette année !', 'Желаю вам в этом году найти свой путь!'],
        ['Que vos efforts de l’an dernier portent leurs fruits cette année !', 'Пусть ваши прошлогодние старания принесут плоды в новом году!'],
        ['Bonne année ! Je vous souhaite un travail qui vous passionne !', 'С Новым годом! Желаю вам работы, которая вас увлекает!'],
        ['Que cette année vous ouvre des portes que vous croyiez fermées !', 'Пусть в этом году перед вами откроются двери, которые вы считали закрытыми!'],
        ['Je vous souhaite de décrocher ce diplôme tant attendu cette année !', 'Желаю вам в этом году получить долгожданный диплом!'],
        ['À toutes les petites victoires que nous fêterons cette année !', 'За все маленькие победы, которые мы отпразднуем в этом году!'],

        ['Pour la nouvelle année, je vous souhaite des matins sans réveil !', 'В новом году желаю вам почаще просыпаться без будильника!'],
        ['Que cette année vous laisse du temps pour ne rien faire, sans culpabiliser !', 'Пусть в этом году у вас будет время бездельничать без чувства вины!'],
        ['Bonne année ! Prenez aussi bien soin de vous que des autres !', 'С Новым годом! Заботьтесь о себе так же бережно, как о других!'],
        ['Je vous souhaite une année de nuits paisibles et de réveils en pleine forme !', 'Желаю вам в новом году спокойных ночей и бодрых пробуждений!'],
        ['Que la musique rythme les plus beaux moments de votre année !', 'Пусть в самые прекрасные минуты нового года для вас звучит музыка!'],
        ['Je vous souhaite de découvrir cette année un livre que vous aurez envie de relire !', 'Желаю вам в этом году найти книгу, которую захочется перечитать!'],
        ['Bonne année ! Moins de soucis, plus de promenades au grand air !', 'С Новым годом! Меньше забот и больше прогулок на свежем воздухе!'],
        ['Je vous souhaite une année douce et chaleureuse comme un soir au coin du feu !', 'Пусть новый год будет тёплым и уютным, как вечер у камина!'],

        ['Cette année, je vous souhaite de voir le soleil se lever sur la mer !', 'Желаю вам в этом году встретить рассвет на море!'],
        ['Que la nouvelle année vous emmène là où vous avez toujours rêvé d’aller !', 'Пусть новый год приведёт вас туда, куда вы всегда мечтали попасть!'],
        ['Bonne année ! Que vos valises reviennent pleines de beaux souvenirs !', 'С Новым годом! Привозите из поездок полные чемоданы тёплых воспоминаний!'],
        ['Bonne année ! Je vous souhaite de voir les champs de lavande en Provence cet été !', 'С Новым годом! Желаю вам этим летом увидеть лавандовые поля Прованса!'],
        ['À toutes les escapades improvisées de cette nouvelle année !', 'За все спонтанные поездки, которые ждут нас в новом году!'],
        ['Que cette année vous fasse découvrir un coin de paradis près de chez vous !', 'Пусть в этом году вы откроете для себя райский уголок рядом с домом!'],
        ['Bonne année ! Je vous souhaite un pique-nique au bord de la Loire !', 'С Новым годом! Желаю вам устроить пикник на берегу Луары!'],
        ['Que votre plus belle aventure de l’année commence par un « oui » !', 'Пусть самое прекрасное приключение этого года начнётся с вашего «да»!'],

        ['Cette année, je vous souhaite de rêver en français !', 'Желаю вам в этом году видеть сны на французском!'],
        ['Bonne année ! Je vous souhaite de comprendre tout un film en français sans sous-titres !', 'С Новым годом! Желаю вам понять целый фильм на французском без субтитров!'],
        ['Que chaque nouveau mot appris cette année vous serve dans une vraie conversation !', 'Пусть каждое новое слово, которое вы выучите в этом году, пригодится вам в живом разговоре!'],
        ['Je vous souhaite de lire votre premier roman en français cette année !', 'Желаю вам в этом году прочитать свой первый роман на французском!'],
        ['Bonne année ! Que les verbes irréguliers deviennent vos amis !', 'С Новым годом! Пусть неправильные глаголы станут вашими друзьями!'],
        ['Cette année, je vous souhaite de chanter en français en comprenant chaque mot !', 'Желаю вам в этом году петь по-французски и понимать каждое слово!'],
        ['Que le français vous permette de vous faire un nouvel ami cette année !', 'Пусть в этом году французский поможет вам найти нового друга!'],
        ['À toutes les belles conversations en français qui nous attendent cette année !', 'За все чудесные беседы на французском, которые ждут нас в новом году!'],
    ];

    public function random(): ?array
    {
        $wishes = $this->read();
        if (!$wishes) {
            return null;
        }

        $seen = session('new_year_wishes_seen', []);
        $remaining = array_diff_key($wishes, array_flip($seen));
        if (!$remaining) {
            $remaining = $wishes;
            if (count($remaining) > 1) {
                unset($remaining[end($seen)]);
            }
            $seen = [];
        }

        $id = array_rand($remaining);
        $seen[] = $id;
        session(['new_year_wishes_seen' => $seen]);
        $wish = $remaining[$id];

        return ['type' => 'new-year-wish', 'text' => $wish['text'], 'translation' => $wish['translation']];
    }

    public function catalog(): ?array
    {
        $wishes = $this->read();
        if ($wishes === null) {
            return null;
        }

        $rows = [];
        foreach ($wishes as $id => $wish) {
            $rows[] = ['id' => $id, ...$wish];
        }

        return $rows;
    }

    public function save(array $wish, ?string $id = null): void
    {
        $this->change($id, $wish);
    }

    public function delete(string $id): void
    {
        $this->change($id, null);
    }

    private function path(): string
    {
        return Storage::disk('local')->path('new-year-wishes.json');
    }

    private function defaults(int $offset = 0): array
    {
        $wishes = [];
        foreach (array_slice(self::DEFAULTS, $offset, null, true) as $index => [$text, $translation]) {
            $wishes['initial-'.$index] = compact('text', 'translation');
        }

        return $wishes;
    }

    private function read(): ?array
    {
        $path = $this->path();
        if (!is_file($path)) {
            return $this->defaults();
        }

        try {
            $data = json_decode(File::get($path), true, 8, JSON_THROW_ON_ERROR);
            // The original file was a flat list, saved when there were 16 defaults.
            $wishes = $data['wishes'] ?? $data;
            $count = $data['defaultsCount'] ?? self::ORIGINAL_COUNT;
            if (!is_array($wishes) || !is_int($count) || $count < 0) {
                throw new RuntimeException('Invalid New Year wishes catalog.');
            }
            foreach ($wishes as $id => $wish) {
                if (!is_string($id) || !is_string($wish['text'] ?? null) || !is_string($wish['translation'] ?? null)) {
                    throw new RuntimeException('Invalid New Year wish.');
                }
            }

            // Add only later releases. Keep deletions, translations and deliberately empty lists.
            if ($wishes && $count < count(self::DEFAULTS)) {
                $existing = array_flip(array_column($wishes, 'text'));
                foreach ($this->defaults($count) as $id => $wish) {
                    if (!isset($existing[$wish['text']]) && !isset($wishes[$id])) {
                        $wishes[$id] = $wish;
                    }
                }
            }

            return $wishes;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private function change(?string $id, ?array $wish): void
    {
        try {
            Cache::store('file')->lock('admin:new-year-wishes', 10)->block(3, function () use ($id, $wish) {
                $wishes = $this->read();
                if ($wishes === null) {
                    throw ValidationException::withMessages(['wish' => 'Не удалось прочитать список пожеланий.']);
                }
                if ($id !== null && !isset($wishes[$id])) {
                    throw ValidationException::withMessages(['wish' => 'Пожелание уже удалено. Обновите страницу.']);
                }

                if ($wish === null) {
                    unset($wishes[$id]);
                } elseif ($id === null) {
                    $wishes = [(string) Str::uuid() => $wish] + $wishes;
                } else {
                    $wishes[$id] = $wish;
                }

                $path = $this->path();
                File::ensureDirectoryExists(dirname($path));
                $data = ['defaultsCount' => count(self::DEFAULTS), 'wishes' => $wishes];
                File::replace($path, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 0600);
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['wish' => 'Не удалось сохранить список пожеланий. Попробуйте ещё раз.']);
        }
    }
}
