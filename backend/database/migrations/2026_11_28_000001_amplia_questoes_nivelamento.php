<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Amplia o banco do teste de nivelamento para 20 questões por nível (A1 a C1 ganham 14 cada) e
 * adiciona o nível C2 (20 questões). Revise as questões antes de usar o resultado em pesquisa.
 */
return new class extends Migration
{
    /**
     * [nível, categoria, enunciado, alternativas, índice da correta]
     */
    private const QUESTOES = [
        ['A1', 'gramatica', 'They ___ from Brazil.', ['is', 'am', 'are', 'be'], 2],
        ['A1', 'gramatica', 'My father ___ coffee every morning.', ['drink', 'drinking', 'is drink', 'drinks'], 3],
        ['A1', 'gramatica', 'I ___ like fish.', ["don't", "doesn't", "isn't", 'not'], 0],
        ['A1', 'gramatica', '___ you speak English?', ['Are', 'Is', 'Does', 'Do'], 3],
        ['A1', 'gramatica', 'I have two ___.', ['childs', 'children', 'childrens', 'child'], 1],
        ['A1', 'gramatica', 'My birthday is ___ May.', ['on', 'at', 'in', 'to'], 2],
        ['A1', 'gramatica', 'The class starts ___ 9 a.m.', ['at', 'in', 'on', 'for'], 0],
        ['A1', 'gramatica', 'That is Maria. That is ___ car.', ['she', 'her', 'hers', 'herself'], 1],
        ['A1', 'vocabulario', 'You use ___ to cut paper.', ['a spoon', 'a pillow', 'a towel', 'scissors'], 3],
        ['A1', 'vocabulario', 'Monday, Tuesday, ___, Thursday.', ['Friday', 'Sunday', 'Wednesday', 'Saturday'], 2],
        ['A1', 'vocabulario', "My mother's sister is my ___.", ['aunt', 'cousin', 'niece', 'grandmother'], 0],
        ['A1', 'vocabulario', 'It is very cold today. Put on your ___.', ['sunglasses', 'coat', 'sandals', 'shorts'], 1],
        ['A1', 'leitura', 'Tom is ten. His sister Ana is eight. Who is older?', ['Ana', 'Both of them', 'Tom', 'Neither of them'], 2],
        ['A1', 'leitura', 'Lucy works in a hospital. She helps sick people every day. What is Lucy\'s job?', ['a teacher', 'a cook', 'a driver', 'a nurse'], 3],

        ['A2', 'gramatica', 'We ___ at home last night.', ['are', 'was', 'be', 'were'], 3],
        ['A2', 'gramatica', 'This is the ___ restaurant in town.', ['better', 'most good', 'best', 'goodest'], 2],
        ['A2', 'gramatica', "There isn't ___ milk in the fridge.", ['some', 'any', 'many', 'a'], 1],
        ['A2', 'gramatica', 'Can you give me ___ advice about my trip?', ['an', 'many', 'a few', 'some'], 3],
        ['A2', 'gramatica', 'What ___ you doing right now?', ['are', 'do', 'did', 'is'], 0],
        ['A2', 'gramatica', 'Look at those dark clouds. It ___ rain.', ['will to', 'goes to', 'is going to', 'going'], 2],
        ['A2', 'gramatica', "She didn't ___ to the party last Saturday.", ['came', 'come', 'coming', 'comes'], 1],
        ['A2', 'gramatica', 'This exercise is ___ the last one.', ['easier than', 'as easy', 'easy than', 'more easy'], 0],
        ['A2', 'vocabulario', 'Can you ___ me the salt, please?', ['borrow', 'pass', 'lend to', 'take'], 1],
        ['A2', 'vocabulario', 'I ___ the bus to work every day.', ['make', 'do', 'take', 'go'], 2],
        ['A2', 'vocabulario', 'A person who flies a plane is a ___.', ['driver', 'sailor', 'waiter', 'pilot'], 3],
        ['A2', 'vocabulario', "I'm going to the ___ to buy some bread.", ['library', 'bakery', 'pharmacy', 'bank'], 1],
        ['A2', 'leitura', 'Paul missed the bus this morning, so he walked to school and arrived late. How did Paul get to school?', ['By bus', 'By car', 'By bike', 'On foot'], 3],
        ['A2', 'leitura', 'Sara usually drinks tea, but today she is drinking coffee because there is no tea at home. What is Sara drinking today?', ['Coffee', 'Tea', 'Juice', 'Water'], 0],

        ['B1', 'gramatica', 'If I ___ you, I would talk to her.', ['am', 'would be', 'were', 'will be'], 2],
        ['B1', 'gramatica', 'We have ___ finished the project, so we can relax now.', ['yet', 'still', 'ever', 'already'], 3],
        ['B1', 'gramatica', 'The new bridge ___ next year.', ['will build', 'will be built', 'is building', 'builds'], 1],
        ['B1', 'gramatica', 'He told me that he ___ tired.', ['was', 'is being', 'were', 'be'], 0],
        ['B1', 'gramatica', 'I enjoy ___ in the mountains.', ['to hike', 'hike', 'hiked', 'hiking'], 3],
        ['B1', 'gramatica', 'She decided ___ a new job.', ['looking for', 'look for', 'to look for', 'looked for'], 2],
        ['B1', 'gramatica', 'If you heat ice, it ___.', ['would melt', 'melts', 'melted', 'had melted'], 1],
        ['B1', 'gramatica', 'How long ___ you known each other?', ['do', 'are', 'did', 'have'], 3],
        ['B1', 'vocabulario', "I can't ___ the noise from the street any longer.", ['stand', 'support', 'afford', 'bear with'], 0],
        ['B1', 'vocabulario', '"Actually" means ___.', ['currently', 'nowadays', 'in fact', 'recently'], 2],
        ['B1', 'vocabulario', 'Please ___ the form and return it to reception.', ['fill on', 'fill in', 'fill at', 'fill up'], 1],
        ['B1', 'vocabulario', 'He ___ a mistake in the test.', ['made', 'did', 'took', 'had'], 0],
        ['B1', 'leitura', 'Mark has worked at a bank since 2015. Before that, he was a teacher. What is Mark\'s job now?', ['He is a teacher.', 'He works at a bank.', 'He is a student.', 'He has no job.'], 1],
        ['B1', 'leitura', 'If the weather is good on Saturday, Julia will go to the beach. Otherwise, she will visit her aunt. What will Julia do if it rains?', ['Go to the beach', 'Stay in bed', 'Go shopping', 'Visit her aunt'], 3],

        ['B2', 'gramatica', 'If she had studied harder, she ___ the exam.', ['would pass', 'would have passed', 'had passed', 'will have passed'], 1],
        ['B2', 'gramatica', 'All the lights are off. They ___ gone out.', ["can't have", "needn't have", 'would have', 'must have'], 3],
        ['B2', 'gramatica', 'She ___ have taken the car; it is still in the garage.', ['must', 'should', "can't", 'would'], 2],
        ['B2', 'gramatica', 'I wish I ___ a car. I hate taking the bus.', ['had', 'have', 'would have', 'will have'], 0],
        ['B2', 'gramatica', 'I wish you ___ making that noise!', ['stop', 'to stop', 'will stop', 'would stop'], 3],
        ['B2', 'gramatica', 'She ___ never seen snow before she moved to Canada.', ['has', 'had', 'was', 'did'], 1],
        ['B2', 'gramatica', 'Never ___ such a beautiful sunset.', ['I have seen', 'I saw', 'have I seen', 'did I saw'], 2],
        ['B2', 'gramatica', 'The report ___ by the time the manager arrived.', ['had been finished', 'has been finished', 'had finished', 'was finishing'], 0],
        ['B2', 'vocabulario', 'I ran ___ an old friend at the supermarket.', ['over', 'into', 'out of', 'off'], 1],
        ['B2', 'vocabulario', 'Can you ___ my cat while I am away?', ['look for', 'look up', 'look into', 'look after'], 3],
        ['B2', 'vocabulario', 'The children were ___ by their grandparents.', ['brought out', 'brought off', 'brought up', 'brought about'], 2],
        ['B2', 'vocabulario', 'We need to ___ a solution before Friday.', ['come up with', 'come down with', 'come in for', 'come along with'], 0],
        ['B2', 'leitura', 'If Anna had left home earlier, she would have caught the train. What happened?', ['She caught the train.', 'She left home early.', 'She stayed at home.', 'She missed the train.'], 3],
        ['B2', 'leitura', 'Tom wishes he had accepted the job offer in Lisbon. What do we know?', ['He accepted the offer.', 'He did not accept the offer.', 'He works in Lisbon now.', 'He will accept the offer soon.'], 1],

        ['C1', 'gramatica', 'If I had taken that job, I ___ in Paris now.', ['would have lived', 'will be living', 'would be living', 'had been living'], 2],
        ['C1', 'gramatica', "If she weren't so stubborn, she ___ the argument yesterday.", ['would avoid', 'would have avoided', 'had avoided', 'will have avoided'], 1],
        ['C1', 'gramatica', '___ I need is a long holiday.', ['What', 'That', 'Which', 'It'], 0],
        ['C1', 'gramatica', 'It was only when I got home ___ I noticed my wallet was missing.', ['when', 'which', 'what', 'that'], 3],
        ['C1', 'gramatica', 'Under no circumstances ___ the door be left unlocked.', ['it should', 'must not', 'you should', 'should'], 3],
        ['C1', 'gramatica', 'Little ___ that the decision would change her life.', ['she knew', 'she did know', 'did she know', 'knew she'], 2],
        ['C1', 'gramatica', 'Were the government ___ taxes, there would be protests.', ['to raise', 'raise', 'raising', 'raised'], 0],
        ['C1', 'gramatica', 'She is said ___ the company in 1998.', ['to found', 'founding', 'having founded', 'to have founded'], 3],
        ['C1', 'vocabulario', 'The researchers ___ an experiment to test the hypothesis.', ['made', 'conducted', 'realized', 'produced'], 1],
        ['C1', 'vocabulario', 'The evidence is far from ___; more research is needed.', ['conclusive', 'inclusive', 'concluding', 'exclusive'], 0],
        ['C1', 'vocabulario', 'Despite repeated warnings, he ___ the risks.', ['undermined', 'undertook', 'underestimated', 'underwent'], 2],
        ['C1', 'vocabulario', '"To scrutinize" means ___.', ['to ignore deliberately', 'to examine closely', 'to praise publicly', 'to delay repeatedly'], 1],
        ['C1', 'leitura', 'Had the committee been informed earlier, the event would not have been postponed. What happened?', ['The committee was informed early.', 'The event was postponed.', 'The event took place as planned.', 'Nobody was ever informed.'], 1],
        ['C1', 'leitura', 'It was the cost, not the design, that led the board to reject the plan. Why was the plan rejected?', ['Because of its cost', 'Because of its design', 'Because of both its cost and its design', 'Because the board did not read it'], 0],

        ['C2', 'gramatica', 'The committee recommended that the proposal ___ rejected.', ['is being', 'be', 'has been', 'will be'], 1],
        ['C2', 'gramatica', 'Should you ___ any further assistance, do not hesitate to contact us.', ['required', 'to require', 'require', 'requiring'], 2],
        ['C2', 'gramatica', 'So severe ___ that the airport was closed.', ['the storm was', 'was the storm', 'the storm has been', 'did the storm'], 1],
        ['C2', 'gramatica', 'Rarely ___ such a compelling argument been made.', ['it has', 'did', 'was', 'has'], 3],
        ['C2', 'gramatica', 'Be that as it ___, we still need to finish by Friday.', ['should', 'can', 'will', 'may'], 3],
        ['C2', 'gramatica', 'Far be it from me ___ you how to run your business.', ['to tell', 'telling', 'tell', 'that I tell'], 0],
        ['C2', 'gramatica', 'Not until the 1990s ___ the theory widely accepted.', ['did', 'it was', 'was', 'had'], 2],
        ['C2', 'gramatica', 'It is not so much the money ___ the principle that bothers me.', ['as', 'than', 'but', 'rather'], 0],
        ['C2', 'gramatica', 'But for his timely advice last year, I ___ a serious mistake.', ['would make', 'had made', 'will have made', 'would have made'], 3],
        ['C2', 'gramatica', 'Try as he ___, he could not open the jar.', ['would', 'might', 'could', 'should'], 1],
        ['C2', 'vocabulario', 'The negotiations reached an ___ and were suspended.', ['impulse', 'imposition', 'impact', 'impasse'], 3],
        ['C2', 'vocabulario', 'After months of debate, the committee finally ___ the bullet and approved the budget cuts.', ['bit', 'chewed', 'took', 'shot'], 0],
        ['C2', 'vocabulario', 'She has a ___ for languages; she speaks six of them fluently.', ['flare', 'flaw', 'flair', 'fluke'], 2],
        ['C2', 'vocabulario', 'His apology seemed ___; nobody believed he meant a word of it.', ['ingenious', 'ingenuous', 'genuine', 'disingenuous'], 3],
        ['C2', 'vocabulario', 'Her argument does not hold ___ under close examination.', ['ground', 'water', 'fire', 'sway'], 1],
        ['C2', 'vocabulario', 'To "pay lip service" to an idea means to ___.', ['support it in words but not in action', 'criticize it openly', 'pay to promote it', 'discuss it in detail'], 0],
        ['C2', 'leitura', 'The minister\'s statement, while not untrue, was economical with the truth. What does this suggest?', ['It was a complete lie.', 'It was very short.', 'It left out important facts.', 'It was entirely accurate and complete.'], 2],
        ['C2', 'leitura', 'Far from welcoming the proposal, the residents greeted it with thinly veiled hostility. How did the residents react?', ['With open enthusiasm', 'With barely hidden opposition', 'With complete indifference', 'With polite approval'], 1],
        ['C2', 'leitura', 'Her latest novel, though hardly a masterpiece, is a vast improvement on her debut. What does the writer think of the debut?', ['It was considerably weaker than the latest novel.', 'It was better than the latest novel.', 'It was a masterpiece.', 'It was as good as the latest novel.'], 0],
        ['C2', 'leitura', 'The report stops short of blaming the manager, but its implications are hard to miss. What does the report do?', ['It openly blames the manager.', 'It clears the manager of any responsibility.', 'It suggests the manager is responsible without saying so directly.', 'It ignores the manager completely.'], 2],
    ];

    public function up(): void
    {
        DB::table('nivelamento_questoes')->insert(array_map(fn (array $q) => [
            'nivel' => $q[0],
            'categoria' => $q[1],
            'enunciado' => $q[2],
            'alternativas' => json_encode($q[3]),
            'correta' => $q[4],
        ], self::QUESTOES));
    }

    public function down(): void
    {
        DB::table('nivelamento_questoes')->whereIn('enunciado', array_column(self::QUESTOES, 2))->delete();
    }
};
