import unittest
from datetime import timedelta
from collect import TODAY, basis, distance, extract
from collections import Counter


class CollectionTests(unittest.TestCase):
    def test_radius(self):
        self.assertEqual(distance(34.0224,-118.2851),0)
        self.assertLess(distance(34.0513,-118.2851),3218.688)
        self.assertGreater(distance(34.0514,-118.2851),3218.688)

    def test_basis(self):
        self.assertEqual(basis('whole unit'),'Per Unit')
        self.assertEqual(basis('1b1b whole unit'),'Per Unit')
        self.assertEqual(basis('Room 2'),'Per Bedroom')
        self.assertEqual(basis('FL2-3'),'Per Bedroom')
        with self.assertRaises(ValueError):
            basis('shared room')

    def test_immediate_requires_exact_match(self):
        p=dict(fullAddress='1 Test St, Los Angeles, CA 90007',coordinates=dict(lat=34.02,lng=-118.29),
               areas=['USC'],id='test',description='Example',name='Test',amenities=[])
        u=dict(name='Unit A',bedrooms=3,bathrooms=2,contentfulId='a', rooms=[
            dict(id='1',price=1200,availableDate=str(TODAY-timedelta(days=5))),
            dict(id='2',price=1300,availableDate=str(TODAY-timedelta(days=5))),
            dict(id='3',price=None,availableDate=str(TODAY))])
        r=extract(p,[u],'Available Rooms private bedrooms',{('Unit A','Room 1$1200Available Now')},
                  'https://www.moohousing.com/properties/test',Counter())
        self.assertEqual([x['key'] for x in r['rows']],['a/Room 1'])


if __name__=='__main__':
    unittest.main()
