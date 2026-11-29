<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Banco fixo de conteúdo das habilidades do teste de nivelamento (A1 a C2): textos de leitura com
 * três perguntas cada, tarefas de escrita e itens de fala (frases para ler em voz alta e perguntas
 * para responder livremente). Todo o material é original. Revise antes de usar o resultado em pesquisa.
 */
return new class extends Migration
{
    /**
     * [nível, título, texto, [[enunciado, alternativas, índice da correta] x3]]
     * Tamanho em palavras: A1 40–60, A2 60–90, B1 90–130, B2 130–170, C1 160–210, C2 180–240.
     */
    private const TEXTOS = [
        // A1 — presente simples, vocabulário muito frequente
        ['A1', 'My Family',
            'My name is Lucas. I am twelve years old. I live in a small house with my family. My mother is a teacher and my father is a cook. I have one sister. Her name is Ana. She is eight. We have a dog. His name is Max. He is black and very friendly.',
            [
                ["What is Lucas's father's job?", ['He is a teacher.', 'He is a cook.', 'He is a doctor.', 'He is a driver.'], 1],
                ['How old is Ana?', ['Twelve', 'Ten', 'Eight', 'Six'], 2],
                ['What color is the dog?', ['Black', 'White', 'Brown', 'Gray'], 0],
            ]],
        ['A1', 'A Day at School',
            'Sara is a student. She gets up at seven every morning. She eats bread and drinks milk. Then she walks to school with her friend Tom. School starts at eight. Sara likes English and music, but she does not like math. After school, she plays tennis in the park.',
            [
                ['How does Sara go to school?', ['By bus', 'By car', 'On foot', 'By bike'], 2],
                ['Which subject does Sara not like?', ['English', 'Music', 'Art', 'Math'], 3],
                ['What does Sara do after school?', ['She plays tennis.', 'She watches TV.', 'She swims.', 'She reads a book.'], 0],
            ]],
        ['A1', 'My Favorite Day',
            'Saturday is my favorite day. I do not work on Saturday. In the morning, I sleep late and have a big breakfast. At noon, I visit my grandmother. She makes soup for me. In the afternoon, I go to the market with my friends. In the evening, we watch a film at home.',
            [
                ['What does the writer do at noon?', ['Goes to the market', 'Visits the grandmother', 'Watches a film', 'Sleeps'], 1],
                ['Who makes soup?', ['The writer', 'A friend', 'The grandmother', 'The mother'], 2],
                ['Where does the writer watch a film?', ['At the cinema', "At a friend's house", 'At the market', 'At home'], 3],
            ]],
        ['A1', 'The City Park',
            'There is a big park near my house. It has tall trees, green grass and a small lake. Many people go there on Sunday. Children play football and old people sit on the benches. I go to the park every morning before work. I run for thirty minutes. It is quiet and beautiful.',
            [
                ['What is in the park?', ['A small lake', 'A big school', 'A cinema', 'A shop'], 0],
                ['When does the writer go to the park?', ['Every evening', 'Only on Sunday', 'Every morning', 'After dinner'], 2],
                ['What does the writer do in the park?', ['Plays football', 'Sits on a bench', 'Swims in the lake', 'Runs'], 3],
            ]],

        // A2 — passado simples, planos, comparações
        ['A2', 'A Weekend in the Mountains',
            'Last weekend, Maria and her brother visited their uncle in the mountains. They took the train on Friday evening, and the trip was three hours long. The weather was cold, but the views were amazing. On Saturday, they walked in the forest and saw a small waterfall. In the evening, their uncle cooked fish from the river. On Sunday it rained all day, so they stayed inside and played cards. They came home tired but happy.',
            [
                ['How did Maria and her brother travel?', ['By car', 'By plane', 'By train', 'By bus'], 2],
                ['What did they see in the forest?', ['A small waterfall', 'Boats on a river', 'A lake', 'A farm'], 0],
                ['Why did they stay inside on Sunday?', ['They were tired.', 'It rained all day.', 'Their uncle was ill.', 'It was very cold.'], 1],
            ]],
        ['A2', 'A New Job',
            'Daniel started a new job last month. He works in a bookshop in the city center. Before this, he worked in a factory, but he did not enjoy it because the work was noisy and boring. Now he helps customers find books, and he often recommends novels to them. The bookshop opens at nine, so Daniel can sleep a little later than before. His salary is lower, but he says he is much happier now.',
            [
                ['Where did Daniel work before?', ['In a bookshop', 'In a factory', 'In a school', 'In a restaurant'], 1],
                ['Why did Daniel not like his old job?', ['The salary was low.', 'It was far from home.', 'It was noisy and boring.', 'It started very late.'], 2],
                ['What is true about his new job?', ['He earns less money than before.', 'He starts work earlier.', 'He works at night.', 'He sells cars.'], 0],
            ]],
        ['A2', 'Healthy Habits',
            'Many people want to be healthy, but they think it is difficult. In fact, small changes can help a lot. For example, you can walk or cycle to work instead of driving. You can also drink more water and eat fruit instead of sweets. Sleep is important too: most adults need seven or eight hours every night. Finally, try to spend less time in front of screens before bed. These simple habits can make you feel better quickly.',
            [
                ['What is the main idea of the text?', ['Being healthy is very expensive.', 'Small changes can improve your health.', 'Adults need to sleep ten hours.', 'Driving to work is a good habit.'], 1],
                ['How many hours of sleep do most adults need?', ['Five or six', 'Six or seven', 'Nine or ten', 'Seven or eight'], 3],
                ['What does the text say about screens?', ['Use them less before bed.', 'Use them to find recipes.', 'Turn them off in the morning.', 'Buy a bigger screen.'], 0],
            ]],
        ['A2', 'The Lost Phone',
            "Yesterday was a bad day for Emma. She left her phone on the bus on her way to work. She only noticed when she wanted to call her friend at lunch. She felt very worried because all her photos were on it. After work, she went to the bus company's office. A kind woman there asked her some questions and then gave her a box. Her phone was inside! A driver found it and brought it to the office.",
            [
                ['Where did Emma lose her phone?', ['At work', 'In a restaurant', 'On the bus', "At her friend's house"], 2],
                ['When did she notice that the phone was missing?', ['In the morning', 'At lunch', 'After work', 'At night'], 1],
                ['Who found the phone?', ['Her friend', 'A kind woman', 'A police officer', 'A bus driver'], 3],
            ]],

        // B1 — experiências, opinião, inferência simples
        ['B1', 'Learning to Cook',
            'When I moved into my first apartment, I could not cook anything except pasta. For the first few months, I spent far too much money on takeaway food, and I did not feel very healthy. Then a friend suggested that I try one new recipe every weekend. At first, many of my meals were disasters: I burned rice, forgot to add salt and once set off the smoke alarm. However, I slowly improved. Now, two years later, I cook almost every day, and I even invite friends for dinner. Cooking has saved me money, but more importantly, it has become a relaxing hobby after a long day at work.',
            [
                ["What did the writer's friend suggest?", ['Taking a cooking course', 'Trying a new recipe every weekend', 'Eating only pasta', 'Ordering healthier takeaway food'], 1],
                ["What can we infer about the writer's first meals?", ['They were often unsuccessful.', 'They were very expensive.', 'Friends loved them.', 'They were always healthy.'], 0],
                ['For the writer, what is the most important benefit of cooking?', ['It saves money.', 'It impresses friends.', 'It is relaxing.', 'It is fast.'], 2],
            ]],
        ['B1', 'Working from Home',
            "Since the company where Laura works changed its rules, she has worked from home three days a week. At the beginning, she loved it. She did not have to spend an hour in traffic, and she could start work in comfortable clothes. After a few weeks, though, she noticed some problems. She missed chatting with her colleagues, and it was hard to stop working in the evening because her laptop was always on the kitchen table. To solve this, she created a small office in a spare room and decided to close the door at six o'clock. Now she feels she has the best of both worlds.",
            [
                ['How often does Laura work from home?', ['Every day', 'Three days a week', 'Two days a week', 'Only on Fridays'], 1],
                ['Why was it difficult for Laura to stop working in the evening?', ['Her boss called her late.', 'She had too much work.', 'Her laptop was always in sight on the kitchen table.', 'Her colleagues sent her messages.'], 2],
                ['What does "the best of both worlds" suggest about Laura now?', ['She wants to return to the office full time.', 'She wants to find a new job.', 'She is still unhappy.', 'She enjoys the advantages of both home and office.'], 3],
            ]],
        ['B1', 'A Summer at the Shelter',
            'Last summer, Pedro spent four weeks volunteering at an animal shelter. He had always liked animals, but he had never looked after them before. His tasks were simple: feeding the dogs and cats, cleaning their cages and taking the dogs for walks. The work was harder than he expected, and some days he went home exhausted. What surprised him most was how quickly the animals trusted him. One old dog, who was afraid of everyone at first, started waiting for him at the gate every morning. When the summer ended, Pedro decided to continue helping at weekends.',
            [
                ["Which task was NOT part of Pedro's work?", ['Feeding the animals', 'Cleaning the cages', 'Walking the dogs', 'Taking the animals to the vet'], 3],
                ['What surprised Pedro the most?', ['How hard the work was', 'How quickly the animals trusted him', 'How many animals there were', 'How short the summer was'], 1],
                ["What can we infer about Pedro's experience?", ['He enjoyed it enough to continue.', 'He regretted it.', 'He wants to become a vet.', 'He only did it for money.'], 0],
            ]],
        ['B1', 'Why Do We Forget?',
            'Have you ever walked into a room and forgotten why you went there? Scientists say this is very common. Our brains receive a huge amount of information every day, and they cannot keep all of it. Instead, they decide what is important and throw away the rest. Information that we repeat or connect to strong emotions is more likely to stay in our memory. This is why we remember a wonderful holiday but forget what we ate last Tuesday. So if you want to remember new words in English, try to use them often and connect them to things you care about.',
            [
                ['According to the text, why do we forget things?', ['We do not sleep enough.', 'We eat the wrong food.', 'Our brains cannot keep all the information they receive.', 'We are getting older.'], 2],
                ['What kind of information do we remember better?', ['Information connected to strong emotions', 'Information we hear only once', 'Information about food', 'Information we read quickly'], 0],
                ['Who is the last part of the text mainly for?', ['Scientists', 'Teachers', 'People planning a holiday', 'People learning a language'], 3],
            ]],

        // B2 — argumentação, vocabulário em contexto, ideia principal
        ['B2', 'The Four-Day Week',
            'Several companies around the world have recently experimented with a four-day working week, keeping salaries the same while reducing hours. Supporters argue that employees who have an extra day off return to work more rested and focused, so productivity does not fall and may even rise. In many trials, staff reported lower stress levels and fewer sick days, and managers found it easier to attract new talent. Nevertheless, the model is not suitable for every business. Hospitals, shops and restaurants, for instance, need to be open throughout the week, which means they would have to hire additional staff to cover the missing day. Critics also point out that some workers end up squeezing five days of tasks into four, which can actually increase pressure. Overall, the evidence suggests that the idea works best when companies rethink how work is organized rather than simply removing a day.',
            [
                ['What is the main purpose of the text?', ['To persuade readers to demand a four-day week', 'To present the advantages and limitations of a four-day week', 'To describe the history of working hours', 'To criticize managers who refuse to change'], 1],
                ['Why might hospitals find the model difficult?', ['They would need to employ more people.', 'Their staff do not want extra days off.', 'Their salaries are too low.', 'They are closed at weekends.'], 0],
                ['The word "squeezing" in the text is closest in meaning to...', ['delaying', 'sharing equally', 'avoiding completely', 'forcing into less time'], 3],
            ]],
        ['B2', 'The Cost of Fast Fashion',
            'Clothes have never been cheaper or easier to buy. Large retailers now release new collections every few weeks, encouraging customers to update their wardrobes constantly. This business model, known as fast fashion, has made trendy clothing accessible to people on almost any budget. For many families, this has been a genuine advantage. However, its environmental cost is considerable. Producing a single cotton shirt can require thousands of liters of water, and synthetic fabrics release tiny plastic fibers every time they are washed. Moreover, because these garments are designed to be cheap rather than durable, many are thrown away after only a few uses. Some consumers are responding by buying second-hand items, repairing what they own or choosing fewer, higher-quality pieces. Whether these individual choices can change an entire industry remains uncertain, but they show that public awareness of the problem is clearly growing.',
            [
                ['According to the text, what is one positive aspect of fast fashion?', ['It uses little water.', 'It makes fashionable clothes affordable.', 'It produces long-lasting garments.', 'It reduces plastic pollution.'], 1],
                ['Why are many fast-fashion garments thrown away quickly?', ['Customers dislike the colors.', 'They cannot be washed.', 'They are made to be cheap rather than durable.', 'Shops ask customers to return them.'], 2],
                ["What is the author's conclusion about consumers' new habits?", ['They will certainly transform the industry.', 'They are completely pointless.', 'They are too expensive for most people.', 'Their impact is unclear, but they show growing awareness.'], 3],
            ]],
        ['B2', 'Teenagers and Sleep',
            "Parents often complain that teenagers stay up late and are impossible to wake in the morning. While it is tempting to blame phones or laziness, research suggests that biology plays a major role. During adolescence, the body begins to release melatonin, the hormone that makes us feel sleepy, around two hours later than it does in younger children or adults. As a result, many teenagers genuinely cannot fall asleep before eleven at night, even if they go to bed earlier. Since most schools start early, students frequently arrive at class having slept far less than the eight to ten hours experts recommend. Some schools that have delayed their start time by an hour have reported better attendance, improved grades and fewer car accidents involving young drivers. Critics, however, worry that later start times complicate transport and parents' work schedules.",
            [
                ['According to the text, what is the main reason teenagers fall asleep late?', ['They use their phones too much.', 'They have too much homework.', 'They are lazy.', 'Their bodies release the sleep hormone later.'], 3],
                ['What does "genuinely" mean in "many teenagers genuinely cannot fall asleep"?', ['really', 'rarely', 'sometimes', 'deliberately'], 0],
                ['Which result of later school start times is NOT mentioned?', ['Better attendance', 'Healthier eating habits', 'Improved grades', 'Fewer car accidents'], 1],
            ]],
        ['B2', 'Can We Trust Online Reviews?',
            "Before booking a hotel or choosing a restaurant, most of us now check online reviews. In theory, these ratings give ordinary customers a powerful voice and help others avoid disappointing experiences. In practice, though, they are less reliable than they seem. Some businesses pay for fake positive reviews, while competitors occasionally post negative ones to damage a rival's reputation. Even genuine reviews can be misleading, because people are far more likely to write about an experience when it was either excellent or terrible; the many customers who were simply satisfied tend to stay silent. Consequently, a place with a handful of furious comments may in fact be perfectly decent. Experts recommend reading a wide range of reviews, paying attention to specific details rather than star ratings, and being suspicious of comments that sound unusually similar.",
            [
                ["What is the writer's main point?", ['Online reviews should be banned.', 'Only experts should write reviews.', 'Online reviews are less trustworthy than they appear.', 'Star ratings are the best guide.'], 2],
                ['Why can genuine reviews be misleading?', ['Customers often lie on purpose.', 'Satisfied customers rarely write reviews.', 'Businesses delete the bad ones.', 'They are usually too long.'], 1],
                ['According to experts, what should readers do?', ['Look at specific details across many reviews.', 'Focus mainly on star ratings.', 'Trust comments that sound similar.', 'Read only the most recent review.'], 0],
            ]],

        // C1 — inferência, atitude do autor, vocabulário mais abstrato
        ['C1', 'The Paradox of Choice',
            "It seems intuitive that having more options should make us happier. After all, a wider selection increases the likelihood that we will find exactly what we want. Yet psychologists have long observed that an abundance of choice can be paralyzing rather than liberating. In one frequently cited experiment, shoppers who were offered a small selection of jams were considerably more likely to make a purchase than those confronted with a display of several dozen varieties. The explanation appears to lie in the mental effort that comparison demands. When alternatives multiply, so does the fear of making the wrong decision, and even a satisfactory choice can leave us haunted by the suspicion that something better was available. This is not to suggest that choice is inherently harmful; few people would willingly return to a world with a single brand of everything. Rather, the research implies that beyond a certain point, additional options yield diminishing returns, and that individuals who settle for what is 'good enough' tend to be more content than those who relentlessly pursue the best.",
            [
                ['What did the jam experiment show?', ['Shoppers preferred stores with many varieties.', 'People were more likely to buy when there were fewer options.', 'Expensive jams sold better.', 'Shoppers ignored the large display.'], 1],
                ["What is the author's attitude towards choice?", ['It is harmful and should be strictly limited.', 'More choice always improves well-being.', 'It is valuable, but too much of it can reduce satisfaction.', 'It is not a subject worth studying.'], 2],
                ['"Diminishing returns" in the last sentence means that additional options...', ['offer less and less benefit.', 'become more expensive.', 'are harder to find.', 'always lead to regret.'], 0],
            ]],
        ['C1', 'Green Spaces in the City',
            'For much of the twentieth century, urban planners treated parks as a pleasant luxury, the first item to be sacrificed when budgets tightened. That view is increasingly difficult to sustain. A growing body of research links access to green spaces with lower rates of anxiety and depression, increased physical activity and even stronger community ties, as neighbors who share a park are more likely to interact. Trees also perform practical functions that are easy to overlook: they absorb rainwater that might otherwise flood streets, filter pollutants and can lower summer temperatures in surrounding areas by several degrees. Nevertheless, the benefits are not evenly distributed. In many cities, wealthier districts enjoy far more greenery than poorer ones, which means that the residents who might gain most from parks often have the least access to them. Some local governments have begun to address this imbalance by converting abandoned land into small gardens, an approach that is relatively inexpensive and allows communities to participate in designing the spaces they will use.',
            [
                ['How did planners traditionally view parks?', ['As essential public infrastructure', 'As a source of income for cities', 'As a cause of urban flooding', 'As a non-essential extra that could be cut'], 3],
                ['Which practical benefit of trees is mentioned?', ['They reduce flooding by absorbing rain.', 'They lower house prices.', 'They attract tourists.', 'They reduce traffic.'], 0],
                ['What problem does the author highlight in the second half of the text?', ['Parks are too expensive to maintain.', 'Poorer areas often have less green space.', 'Small gardens attract crime.', 'People rarely use parks.'], 1],
            ]],
        ['C1', 'Online Courses Reconsidered',
            "When online courses first became widely available, enthusiasts predicted that they would democratize education, allowing anyone with an internet connection to learn from the world's leading experts. A decade later, the picture is considerably more nuanced. Enrollment figures were indeed impressive, but completion rates were strikingly low, often below ten percent. Those who did finish tended to be people who already held degrees, which suggests that online learning had reinforced existing advantages rather than eliminated them. The reasons for this pattern are not hard to identify. Studying alone requires considerable self-discipline, and without the structure of fixed classes or the encouragement of peers, many learners gradually drift away. That said, it would be unfair to dismiss online education as a failure. For motivated adults seeking specific skills, it offers flexibility that traditional institutions cannot match, and courses that combine digital materials with regular live interaction have achieved far better results. The lesson, perhaps, is that technology can widen access to information, but learning remains a fundamentally social activity.",
            [
                ['According to the text, who tended to complete online courses?', ['Mainly people with no previous education', 'Mainly teenagers', 'Mainly people who were already well educated', 'Mainly university professors'], 2],
                ['"Drift away" is closest in meaning to...', ['travel abroad.', 'argue with the teachers.', 'study more intensively.', 'gradually stop participating.'], 3],
                ["What is the author's overall attitude to online education?", ['Enthusiastic and uncritical', 'Balanced: it has limits but also real value', 'Completely dismissive', 'Indifferent'], 1],
            ]],
        ['C1', 'The Value of Boredom',
            'In an age of constant digital stimulation, boredom has acquired a reputation as something to be eliminated at all costs. The moment we find ourselves waiting in line or sitting on a train, most of us instinctively reach for our phones. Yet some psychologists argue that this reflex may come at a price. Boredom, they suggest, is not merely an unpleasant state but a signal that our current activity is failing to engage us, prompting us to seek something more meaningful. Several studies have found that people who first completed a deliberately dull task, such as copying numbers from a phone book, subsequently performed better on tests of creative thinking than those who had not. The wandering mind, it seems, makes unexpected connections when it is left to its own devices. None of this means we should actively pursue tedium. However, it may be worth resisting the urge to fill every idle moment, and allowing ourselves occasionally to simply do nothing for a while.',
            [
                ['According to some psychologists, what is the function of boredom?', ['It signals that we need something more engaging.', 'It helps us fall asleep.', 'It improves our memory for numbers.', 'It reduces stress.'], 0],
                ['What did the studies find?', ['Boring tasks made people less creative afterwards.', 'Using phones improved creative thinking.', 'People who first did a boring task later did better on creativity tests.', 'Copying numbers improved long-term memory.'], 2],
                ["Which statement best reflects the author's view?", ['We should look for boring activities as often as possible.', 'Phones should be banned in public places.', 'Boredom is always harmful.', 'We should not rush to fill every quiet moment.'], 3],
            ]],

        // C2 — sintaxe complexa, nuance, tom e atitude do autor
        ['C2', 'The Myth of Multitasking',
            'Few boasts are more common in job interviews than the claim to be an accomplished multitasker. The phrase conjures up an image of effortless efficiency: a person fielding emails, attending a meeting and drafting a report, all without breaking a sweat. Cognitive science, however, paints a rather less flattering picture. What we experience as doing several things at once is, in most cases, the brain switching rapidly between tasks, and each switch exacts a small but measurable toll on attention. Over the course of a day, these costs accumulate, so that the habitual multitasker may well accomplish less, and to a lower standard, than a colleague who tackles one thing at a time. More troubling still, studies suggest that heavy multitaskers are often the worst judges of their own performance, mistaking the feeling of busyness for genuine productivity. None of this is to deny that some combinations of activity are perfectly manageable; few of us struggle to listen to music while washing the dishes. The difficulty arises when two tasks compete for the same mental resources, as reading and conversing invariably do. Perhaps, then, the skill truly worth advertising is not the ability to juggle many demands, but the discipline to set most of them aside.',
            [
                ['According to the text, what usually happens when we "multitask"?', ['The brain processes all the tasks simultaneously.', 'The brain rapidly alternates between tasks.', 'Attention improves with each new task.', 'Each task requires less effort.'], 1],
                ['What is "more troubling" about heavy multitaskers?', ['They are often unaware of how poorly they perform.', 'They refuse to work in teams.', 'They exaggerate in job interviews.', 'They cannot listen to music while working.'], 0],
                ['How would you describe the final sentence?', ['Resigned and pessimistic', 'Enthusiastic about new technology', 'Gently ironic, turning a common boast on its head', 'Angry and accusatory'], 2],
            ]],
        ['C2', 'What Translation Gives',
            "It is often said that poetry is what gets lost in translation, and anyone who has compared a beloved poem with its rendering in another language will recognize the sentiment. Words rarely map neatly onto one another; each carries a halo of associations, sounds and connotations that resists transplantation. A term that evokes warmth and nostalgia in one culture may sound clinical or even faintly comic in another. Translators, therefore, are perpetually forced into compromise, deciding whether to preserve literal meaning at the expense of rhythm, or to capture the spirit of a line while taking liberties with its content. Yet to dwell exclusively on what is lost is to overlook what translation makes possible. Without it, the vast majority of readers would be cut off from most of the world's literature, and a great many texts would have no life beyond their original audience. Moreover, a skillful translation can illuminate aspects of a work that native readers, blinded by familiarity, may never have noticed. Rather than a pale copy of the original, then, a translation might more fruitfully be regarded as a new work in its own right, one that inevitably differs from its source but need not be inferior to it.",
            [
                ['Why, according to the text, is translation inherently difficult?', ['Translators are rarely well paid.', 'Most poems are too long to translate.', 'Readers dislike foreign literature.', 'Words carry associations that do not transfer neatly.'], 3],
                ['The phrase "blinded by familiarity" suggests that native readers...', ['cannot read the original language well.', 'know the work so well that they overlook some of its qualities.', 'prefer translated versions.', 'have never actually read the work.'], 1],
                ["What is the author's main argument?", ['Translation inevitably destroys poetry.', 'Only native readers can truly understand a text.', 'Literal translation is always preferable.', 'A translation can be valued as a new work rather than an inferior copy.'], 3],
            ]],
        ['C2', 'Confidence and Competence',
            'There is a curious asymmetry in the way confidence and competence are distributed. Those with only a superficial grasp of a subject frequently overestimate their abilities, while genuine experts, acutely aware of how much remains unknown, are often the first to hedge their conclusions. This tendency, which psychologists have documented across fields as diverse as grammar, logic and humor, carries uncomfortable implications for public debate. In a crowded media landscape that rewards boldness, the confident amateur tends to command more attention than the cautious specialist, whose careful qualifications can be mistaken for evasiveness or even ignorance. It would be glib, however, to conclude that confidence is always a warning sign. Experts are by no means immune to error, and history offers ample examples of established authorities clinging to theories long after the evidence had turned against them. The point, rather, is that the manner in which a claim is delivered tells us remarkably little about its accuracy. Learning to tolerate, and even to value, a measure of uncertainty may be one of the more demanding intellectual habits we can cultivate, but in an era awash with assertions, it is arguably among the most necessary.',
            [
                ['What "asymmetry" does the author describe?', ['Experts are usually more confident than beginners.', 'Confidence and competence always rise together.', 'People with limited knowledge often feel more confident than experts.', 'Amateurs tend to avoid public debate.'], 2],
                ['What is the author\'s central point about how claims are expressed?', ['The way a claim is delivered says little about whether it is true.', 'Confident speakers are usually experts.', 'The media generally prefers cautious specialists.', 'Expressing uncertainty is a sign of ignorance.'], 0],
                ['The word "hedge" in the second sentence is closest in meaning to...', ['publish widely.', 'qualify cautiously.', 'defend aggressively.', 'abandon entirely.'], 1],
            ]],
        ['C2', 'The Leisure That Never Came',
            'Economists of the early twentieth century confidently predicted that, as productivity rose, working hours would steadily decline until leisure became the dominant feature of ordinary life. By now, according to some forecasts, we should be working no more than fifteen hours a week. That this prophecy has so conspicuously failed to materialize is one of the more intriguing puzzles of modern economic history. Part of the explanation is that, rather than converting productivity gains into free time, societies have largely chosen to convert them into consumption; our appetite for goods and services has proved remarkably elastic. Yet this account, while plausible, is incomplete. For many professionals, work has become bound up with identity and status to such an extent that long hours are worn almost as a badge of honor, and the prospect of idleness provokes anxiety rather than relief. Meanwhile, those in less secure employment frequently cannot afford to work less, however much they might wish to. The predicted age of leisure, in other words, foundered not on any technical obstacle but on a tangle of economic pressures and cultural values that the forecasters, for all their sophistication, did not foresee.',
            [
                ['What does "elastic" mean as used in the text?', ['Fragile and easily damaged', 'Fixed and predictable', 'Slowly declining', 'Able to keep expanding'], 3],
                ['What does the author think of the explanation based on consumption?', ['It is plausible but incomplete.', 'It is entirely mistaken.', 'It is the only valid explanation.', 'It was proposed by the original forecasters.'], 0],
                ['According to the text, why did the predicted age of leisure not arrive?', ['Technology failed to raise productivity.', 'Governments prohibited shorter working weeks.', 'A combination of economic pressures and cultural values prevented it.', 'Workers demanded longer hours to earn more.'], 2],
            ]],
    ];

    /**
     * [nível, enunciado] — tarefas para respostas de 40 a 120 palavras.
     */
    private const TAREFAS_ESCRITA = [
        ['A1', 'Write about yourself. Say your name, how old you are and where you live. Also say what you like to do in your free time.'],
        ['A1', 'Write about a person in your family. Say who the person is, what he or she looks like and what he or she likes to do.'],
        ['A1', 'Write about your home. Say where it is, how many rooms it has and which room is your favorite.'],

        ['A2', 'Write a short email to a friend about your plans for next weekend. Say where you are going, who you are going with and what you are going to do there.'],
        ['A2', 'Write a message to a friend to invite him or her to your birthday party. Say when and where the party is, what you are going to do and what your friend should bring.'],
        ['A2', 'Write about your last holiday or a special day you remember. Say where you went, what you did and whether you enjoyed it.'],

        ['B1', 'Describe a memorable experience you had on a trip. Explain where you were, what happened and how you felt about it.'],
        ['B1', 'Some people prefer to live in a big city, while others prefer a small town. Which do you prefer? Give your opinion and at least two reasons to support it.'],
        ['B1', 'Write about a skill you would like to learn in the future. Explain what the skill is, why it is important to you and how you plan to learn it.'],

        ['B2', 'Many students now take classes online instead of in a classroom. Discuss the advantages and disadvantages of online learning, and say which option you think is better.'],
        ['B2', 'Some people believe that social media brings people closer together, while others think it makes them more isolated. Discuss both views and give your own opinion.'],
        ['B2', 'Your town is considering banning cars from the city center. Write a short article discussing the benefits and drawbacks of this idea, and state your own position.'],

        ['C1', "Write a short proposal to your school or company suggesting one change that would improve people's well-being. Describe the change, explain its benefits and respond to one possible objection."],
        ['C1', "'Governments should invest more in public transport than in new roads.' Write a well-structured argument for or against this statement, supporting your view with clear reasons and a relevant example."],
        ['C1', 'Write a formal letter to a local newspaper arguing that cultural activities such as museums and theaters deserve more public funding. Present your main argument, support it with an example and respond to a likely counterargument.'],

        ['C2', 'Write a critical review of a book, film or series you know well. Assess its strengths and weaknesses, comment on the choices its creators made and conclude with a balanced judgment.'],
        ['C2', "'Technological progress has made our lives more convenient, but not necessarily better.' Write a persuasive piece that takes a nuanced position on this claim, acknowledges the complexity of the issue and ends with a clear stance."],
        ['C2', 'Some argue that success is determined more by luck than by effort. Write a short reflective essay that critically examines this view, challenges at least one common assumption and reaches a reasoned conclusion.'],
    ];

    /**
     * [nível, tipo, texto] — 'leitura' é lida em voz alta e comparada palavra a palavra com o
     * reconhecimento de voz do navegador (sem números em algarismos, contrações, siglas ou hífens);
     * 'pergunta' é respondida livremente em duas a quatro frases.
     */
    private const ITENS_FALA = [
        ['A1', 'leitura', 'I like green apples.'],
        ['A1', 'leitura', 'My sister has a small cat.'],
        ['A1', 'leitura', 'We eat dinner at home.'],
        ['A1', 'leitura', 'The sun is very hot today.'],
        ['A1', 'leitura', 'He reads a book every night.'],
        ['A1', 'leitura', 'Where is the train station?'],
        ['A1', 'pergunta', 'What do you usually eat for breakfast?'],
        ['A1', 'pergunta', 'Can you describe your bedroom?'],
        ['A1', 'pergunta', 'What do you like to do on the weekend?'],

        ['A2', 'leitura', 'I went to the beach with my friends.'],
        ['A2', 'leitura', 'She is cooking rice and vegetables for lunch.'],
        ['A2', 'leitura', 'Can you help me carry these bags?'],
        ['A2', 'leitura', 'We are going to visit our grandparents tomorrow.'],
        ['A2', 'leitura', 'The museum closes early on the weekend.'],
        ['A2', 'leitura', 'My brother is taller than my father.'],
        ['A2', 'pergunta', 'What did you do last weekend?'],
        ['A2', 'pergunta', 'Tell me about your best friend. What is he or she like?'],
        ['A2', 'pergunta', 'What are your plans for your next holiday?'],

        ['B1', 'leitura', 'I have never seen such a beautiful sunset before.'],
        ['B1', 'leitura', 'If it rains tomorrow, we will stay at home and watch a film.'],
        ['B1', 'leitura', 'She has been working at the hospital for three years.'],
        ['B1', 'leitura', 'The teacher asked us to finish the project by next week.'],
        ['B1', 'leitura', 'Could you tell me how to get to the library?'],
        ['B1', 'leitura', 'I usually take the bus because parking is very expensive.'],
        ['B1', 'pergunta', 'What is the best trip you have ever taken, and why?'],
        ['B1', 'pergunta', 'Do you prefer studying alone or with other people? Why?'],
        ['B1', 'pergunta', 'How has your town or city changed in recent years?'],

        ['B2', 'leitura', 'Although the weather was terrible, thousands of people came to watch the concert.'],
        ['B2', 'leitura', 'The company has decided to reduce its energy consumption over the next decade.'],
        ['B2', 'leitura', 'If I had known about the traffic, I would have left much earlier.'],
        ['B2', 'leitura', 'Many scientists believe that regular exercise improves both memory and concentration.'],
        ['B2', 'leitura', 'The report suggests that young people are reading fewer printed newspapers than before.'],
        ['B2', 'leitura', 'Would you mind explaining the main difference between these two options?'],
        ['B2', 'pergunta', 'Should people be allowed to work from home whenever they want? Why or why not?'],
        ['B2', 'pergunta', 'What are the advantages and disadvantages of living in a big city?'],
        ['B2', 'pergunta', 'How has technology changed the way people communicate?'],

        ['C1', 'leitura', 'Despite considerable progress in recent years, access to clean water remains a serious challenge in many regions.'],
        ['C1', 'leitura', 'Had the government acted sooner, the economic consequences might have been far less severe.'],
        ['C1', 'leitura', 'The committee is expected to announce its decision once all the evidence has been carefully reviewed.'],
        ['C1', 'leitura', 'It is widely acknowledged that early education has a lasting impact on later achievement.'],
        ['C1', 'leitura', 'Not only did the project exceed its budget, but it also failed to meet the original deadline.'],
        ['C1', 'leitura', 'The more we rely on technology for simple tasks, the less we practice basic skills.'],
        ['C1', 'pergunta', "To what extent should governments be responsible for people's health?"],
        ['C1', 'pergunta', 'What qualities make someone a good leader, and why?'],
        ['C1', 'pergunta', 'How might education need to change over the next twenty years?'],

        ['C2', 'leitura', 'Notwithstanding the initial skepticism of several critics, the exhibition went on to attract record numbers of visitors.'],
        ['C2', 'leitura', 'Were it not for the generosity of anonymous donors, the research would never have been completed.'],
        ['C2', 'leitura', 'The novelist deftly weaves together personal memory and historical fact, leaving readers uncertain where one ends and the other begins.'],
        ['C2', 'leitura', 'It remains to be seen whether these ambitious reforms will translate into meaningful improvements for ordinary citizens.'],
        ['C2', 'leitura', 'Seldom has a single discovery so profoundly altered our understanding of the natural world.'],
        ['C2', 'leitura', 'Far from being a sign of weakness, the willingness to admit uncertainty is often a hallmark of genuine expertise.'],
        ['C2', 'pergunta', 'If you could change one widely accepted belief in society, what would it be and why?'],
        ['C2', 'pergunta', 'Is it ever justifiable to break a rule in order to do what you believe is right?'],
        ['C2', 'pergunta', 'How do you think future generations will judge the way we live today?'],
    ];

    public function up(): void
    {
        DB::table('nivelamento_textos')->insert(array_map(fn (array $t) => [
            'nivel' => $t[0],
            'titulo' => $t[1],
            'texto' => $t[2],
            'perguntas' => json_encode(array_map(fn (array $p) => [
                'enunciado' => $p[0],
                'alternativas' => $p[1],
                'correta' => $p[2],
            ], $t[3]), JSON_UNESCAPED_UNICODE),
        ], self::TEXTOS));

        DB::table('nivelamento_tarefas_escrita')->insert(array_map(fn (array $t) => [
            'nivel' => $t[0],
            'enunciado' => $t[1],
        ], self::TAREFAS_ESCRITA));

        DB::table('nivelamento_itens_fala')->insert(array_map(fn (array $i) => [
            'nivel' => $i[0],
            'tipo' => $i[1],
            'texto' => $i[2],
        ], self::ITENS_FALA));
    }

    public function down(): void
    {
        DB::table('nivelamento_textos')->whereIn('titulo', array_column(self::TEXTOS, 1))->delete();
        DB::table('nivelamento_tarefas_escrita')->whereIn('enunciado', array_column(self::TAREFAS_ESCRITA, 1))->delete();
        DB::table('nivelamento_itens_fala')->whereIn('texto', array_column(self::ITENS_FALA, 2))->delete();
    }
};
